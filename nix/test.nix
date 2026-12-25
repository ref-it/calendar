self:
{ pkgs, ... }:

{
  name = "calendar";

  nodes.machine = {
    imports = [ self.nixosModules.default ];

    services.calendar = {
      enable = true;
      hostName = "localhost";
      appUrl = "http://localhost";
      oidc = {
        baseUrl = "https://id.example.org/realms/main";
        clientId = "kalender";
        clientSecretFile = pkgs.writeText "oidc-secret" ''geheim"$\x'';
        allowedGroups = [ "kalender-admins" ];
        adminGroups = [ "kalender-admins" ];
      };
      settings.APP_NAME = "Testkalender";
    };

    environment.systemPackages = [ pkgs.curl ];
    virtualisation.memorySize = 2048;
  };

  testScript = ''
    machine.wait_for_unit("calendar-setup.service")
    machine.wait_for_unit("phpfpm-calendar.service")
    machine.wait_for_unit("nginx.service")
    machine.wait_for_open_port(80)

    with subtest("Seiten werden ausgeliefert"):
        machine.succeed("curl -fsS http://localhost/up")
        html = machine.succeed("curl -fsS http://localhost/")
        assert "Testkalender" in html, html
        css = machine.succeed("curl -fsS http://localhost/ | grep -o '/build/assets/app-[^\"]*\\.css' | head -1").strip()
        machine.succeed(f"curl -fsS http://localhost{css} | grep -q adwaita")
        machine.succeed("curl -fsS http://localhost/groups")
        machine.succeed("curl -fsS 'http://localhost/events.json?start=2027-01-01&end=2027-02-01'")

    with subtest("Geheimnisse landen unverändert in der .env"):
        machine.succeed("calendar-artisan tinker --execute 'echo config(\"services.openidconnect.client_secret\");' | grep -qxF 'geheim\"$\\x'")
        machine.succeed("stat -c %a /var/lib/calendar/.env | grep -qx 600")
        machine.succeed("test -s /var/lib/calendar/app-key")

    with subtest("Hochgeladene Dateien sind erreichbar, private nicht"):
        machine.succeed("sudo -u calendar sh -c 'echo logo > /var/lib/calendar/storage/app/public/test.txt'")
        machine.succeed("curl -fsS http://localhost/storage/test.txt | grep -qx logo")
        machine.fail("curl -fsS http://localhost/.env")
        machine.fail("curl -fsS http://localhost/storage/../.env")
        machine.succeed("sudo -u calendar sh -c 'umask 077; mkdir -p /var/lib/calendar/storage/app/public/logos && echo png > /var/lib/calendar/storage/app/public/logos/x.png'")
        machine.fail("sudo -u nginx cat /var/lib/calendar/storage/app/public/logos/x.png")
        machine.succeed("curl -fsS http://localhost/storage/logos/x.png | grep -qx png")
        machine.succeed("sudo -u calendar sh -c 'echo geheim > /var/lib/calendar/storage/app/private/geheim.txt'")
        machine.fail("curl -fsS http://localhost/storage/geheim.txt")

    with subtest("Scheduler und Verwaltung"):
        machine.succeed("systemctl start calendar-scheduler.service")
        machine.succeed("calendar-artisan migrate:status | grep -q Ran")
        machine.succeed("calendar-artisan calendar:sync")

    with subtest("Monitore und WebSocket"):
        machine.wait_for_unit("calendar-reverb.service")
        machine.wait_for_open_port(8080)
        machine.succeed("test -s /var/lib/calendar/reverb-key -a -s /var/lib/calendar/reverb-secret")
        token = machine.succeed("calendar-artisan tinker --execute 'echo App\\Models\\Monitor::create([\"name\" => \"Foyer\", \"slides\" => [\"events\"]])->token;'").strip()
        html = machine.succeed(f"curl -fsS http://localhost/display/{token}")
        assert "monitorDisplay" in html, html
        machine.succeed(f"curl -fsS http://localhost/display/{token}/data.json | grep -q Foyer")
        machine.fail("curl -fsS http://localhost/display/falsch")
        key = machine.succeed("cat /var/lib/calendar/reverb-key").strip()
        def websocket(origin):
            machine.execute(
                f"curl -si -m 3 -o /tmp/ws.txt -H 'Origin: {origin}' -H 'Connection: Upgrade' -H 'Upgrade: websocket' "
                f"-H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' 'http://localhost/app/{key}?protocol=7'"
            )
            return machine.succeed("cat /tmp/ws.txt")

        assert "pusher:connection_established" in websocket("http://localhost")
        assert "pusher:connection_established" not in websocket("https://fremd.example.org")
        machine.succeed("systemctl show -p CapabilityBoundingSet calendar-reverb.service | grep -qx 'CapabilityBoundingSet='")
        machine.succeed("calendar-artisan tinker --execute 'App\\Events\\MonitorUpdated::dispatch(App\\Models\\Monitor::first());'")

    with subtest("Neustart behält Schlüssel"):
        key = machine.succeed("cat /var/lib/calendar/app-key /var/lib/calendar/reverb-key")
        machine.succeed("systemctl restart calendar-setup.service phpfpm-calendar.service")
        assert key == machine.succeed("cat /var/lib/calendar/app-key /var/lib/calendar/reverb-key")
        machine.succeed("curl -fsS http://localhost/up")
  '';
}
