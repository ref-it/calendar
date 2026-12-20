{
  config,
  lib,
  pkgs,
  modulesPath,
  ...
}:

let
  inherit (lib)
    mkEnableOption
    mkIf
    mkOption
    types
    ;

  cfg = config.services.calendar;

  package = cfg.package.override { inherit (cfg) dataDir theme publicFiles; };
  inherit (package) php appDir;

  artisan = "${php}/bin/php ${appDir}/artisan";

  envValue =
    v:
    if lib.isBool v then
      lib.boolToString v
    else if lib.isList v then
      lib.concatStringsSep "," v
    else
      toString v;

  # Doppelte Anführungszeichen; phpdotenv kennt darin \\ \" \$ und \n
  quote =
    v: ''"${lib.replaceStrings [ "\\" "\"" "$" "\n" ] [ "\\\\" "\\\"" "\\$" "\\n" ] (envValue v)}"'';

  env = {
    APP_ENV = "production";
    APP_DEBUG = false;
    APP_URL = cfg.appUrl;
    LOG_CHANNEL = "daily";
    SESSION_DRIVER = "database";
    SESSION_SECURE_COOKIE = lib.hasPrefix "https://" cfg.appUrl;
    CACHE_STORE = "database";
    QUEUE_CONNECTION = "database";
    DB_CONNECTION = "pgsql";
    DB_HOST = cfg.database.host;
    DB_PORT = cfg.database.port;
    DB_DATABASE = cfg.database.name;
    DB_USERNAME = cfg.database.user;
    OIDC_BASE_URL = cfg.oidc.baseUrl;
    OIDC_CLIENT_ID = cfg.oidc.clientId;
    OIDC_REDIRECT_URI = "${cfg.appUrl}/auth/oidc/callback";
    OIDC_ALLOWED_GROUPS = cfg.oidc.allowedGroups;
    OIDC_GROUPS_CLAIM = cfg.oidc.groupsClaim;
    OIDC_CREATE_USERS = cfg.oidc.createUsers;
  }
  // cfg.settings;

  envFile = pkgs.writeText "calendar.env" (
    lib.concatStrings (
      lib.mapAttrsToList (name: value: "${name}=${quote value}\n") (lib.filterAttrs (_: v: v != null) env)
    )
  );

  credentials = lib.filterAttrs (_: file: file != null) {
    app-key = cfg.appKeyFile;
    oidc-client-secret = cfg.oidc.clientSecretFile;
    db-password = cfg.database.passwordFile;
    environment = cfg.environmentFile;
  };

  calendar-artisan = pkgs.writeShellScriptBin "calendar-artisan" ''
    cd ${appDir}
    if [[ "$(${pkgs.coreutils}/bin/id -un)" != ${lib.escapeShellArg cfg.user} ]]; then
      exec ${config.security.wrapperDir}/sudo -u ${lib.escapeShellArg cfg.user} -- ${artisan} "$@"
    fi
    exec ${artisan} "$@"
  '';

  localDatabase = cfg.database.createLocally;
in
{
  options.services.calendar = {
    enable = mkEnableOption "the calendar";

    package = mkOption {
      type = types.package;
      description = "The calendar package (overridden with `dataDir`, `theme` and `publicFiles`).";
    };

    user = mkOption {
      type = types.str;
      default = "calendar";
      description = "User running PHP-FPM, the scheduler and the setup.";
    };

    group = mkOption {
      type = types.str;
      default = "calendar";
      description = "Group of the user; nginx joins it to serve uploaded logos.";
    };

    dataDir = mkOption {
      type = types.str;
      default = "/var/lib/calendar";
      description = "Directory for storage/, bootstrap/cache, .env and the generated APP_KEY.";
    };

    hostName = mkOption {
      type = types.str;
      example = "kalender.example.org";
      description = "Name of the nginx virtual host.";
    };

    appUrl = mkOption {
      type = types.str;
      default = "https://${cfg.hostName}";
      defaultText = lib.literalExpression ''"https://''${config.services.calendar.hostName}"'';
      description = "Public URL (APP_URL). If it starts with https://, the session cookie is only sent over HTTPS.";
    };

    appKeyFile = mkOption {
      type = types.nullOr types.path;
      default = null;
      description = ''
        File containing the APP_KEY (`base64:…`, e.g. from `php artisan key:generate --show`).
        If unset, a key is generated in `dataDir/app-key` on first start.
      '';
    };

    theme = mkOption {
      type = types.nullOr types.path;
      default = null;
      example = lib.literalExpression "./theme.css";
      description = "Custom colour scheme (template: resources/css/theme.css.example).";
    };

    publicFiles = mkOption {
      type = types.attrsOf types.path;
      default = { };
      example = lib.literalExpression ''
        {
          "logo.svg" = ./logo.svg;
          "logo-small.svg" = ./logo-small.svg;
          "favicon.svg" = ./favicon.svg;
        }
      '';
      description = "Instance-specific files in public/ (logos, favicons).";
    };

    database = {
      createLocally = mkOption {
        type = types.bool;
        default = true;
        description = "Create a local PostgreSQL database (peer authentication over the Unix socket, no password).";
      };

      host = mkOption {
        type = types.str;
        default = "/run/postgresql";
        description = "Host or socket directory of the PostgreSQL server.";
      };

      port = mkOption {
        type = types.port;
        default = 5432;
        description = "Port of the PostgreSQL server.";
      };

      name = mkOption {
        type = types.str;
        default = "calendar";
        description = "Database name.";
      };

      user = mkOption {
        type = types.str;
        default = cfg.user;
        defaultText = lib.literalExpression "config.services.calendar.user";
        description = "Database user.";
      };

      passwordFile = mkOption {
        type = types.nullOr types.path;
        default = null;
        description = "File containing the database password (remote databases only).";
      };
    };

    oidc = {
      baseUrl = mkOption {
        type = types.nullOr types.str;
        default = null;
        example = "https://id.example.org/realms/main";
        description = "Issuer URL of the identity provider (OIDC_BASE_URL).";
      };

      clientId = mkOption {
        type = types.nullOr types.str;
        default = null;
        description = "Client-ID (OIDC_CLIENT_ID).";
      };

      clientSecretFile = mkOption {
        type = types.nullOr types.path;
        default = null;
        description = "File containing the client secret (OIDC_CLIENT_SECRET).";
      };

      allowedGroups = mkOption {
        type = types.listOf types.str;
        default = [ ];
        example = [ "kalender-admins" ];
        description = "Only members of these groups may access the admin backend. Empty = every account at the identity provider.";
      };

      groupsClaim = mkOption {
        type = types.str;
        default = "groups";
        description = "Claim containing the groups.";
      };

      createUsers = mkOption {
        type = types.bool;
        default = true;
        description = "Create unknown users on their first login.";
      };
    };

    settings = mkOption {
      type =
        with types;
        attrsOf (
          nullOr (oneOf [
            bool
            int
            str
            (listOf str)
          ])
        );
      default = { };
      example = {
        APP_NAME = "Kalender";
        CALENDAR_SYNC_PAST_DAYS = 90;
        CSP_HOSTS = [ "https://tiles.example.org" ];
      };
      description = ''
        Additional .env settings (see .env.example); lists are joined with commas.
        Do not put secrets here, they end up in the Nix store: use `environmentFile` instead.
      '';
    };

    environmentFile = mkOption {
      type = types.nullOr types.path;
      default = null;
      description = "File in .env format appended to the generated .env (for additional secrets).";
    };

    poolSettings = mkOption {
      type =
        with types;
        attrsOf (oneOf [
          bool
          int
          str
        ]);
      default = { };
      description = "Additional settings for the PHP-FPM pool.";
    };

    nginx = mkOption {
      type = types.submodule (
        import (modulesPath + "/services/web-servers/nginx/vhost-options.nix") { inherit config lib; }
      );
      default = { };
      example = lib.literalExpression ''
        {
          forceSSL = true;
          enableACME = true;
        }
      '';
      description = "Additional settings for the nginx virtual host.";
    };
  };

  config = mkIf cfg.enable {
    assertions = [
      {
        assertion =
          localDatabase -> cfg.database.user == cfg.user && cfg.database.name == cfg.database.user;
        message = "services.calendar: with database.createLocally, database.user and database.name must equal services.calendar.user (peer authentication).";
      }
    ];

    warnings = lib.optional (cfg.oidc.allowedGroups == [ ]) ''
      services.calendar.oidc.allowedGroups is empty: every account at the identity provider can access the admin backend.
    '';

    users.users.${cfg.user} = {
      isSystemUser = true;
      inherit (cfg) group;
      home = cfg.dataDir;
    };
    users.groups.${cfg.group} = { };
    users.users.${config.services.nginx.user}.extraGroups = [ cfg.group ];

    environment.systemPackages = [ calendar-artisan ];

    services.postgresql = mkIf localDatabase {
      enable = true;
      ensureDatabases = [ cfg.database.name ];
      ensureUsers = [
        {
          name = cfg.database.user;
          ensureDBOwnership = true;
        }
      ];
    };

    # nginx (Gruppe) darf nur storage/app/public lesen
    systemd.tmpfiles.settings."10-calendar" =
      let
        dir = mode: {
          d = {
            inherit mode;
            inherit (cfg) user group;
          };
        };
      in
      {
        ${cfg.dataDir} = dir "0750";
        "${cfg.dataDir}/cache" = dir "0700";
        "${cfg.dataDir}/storage" = dir "0750";
        "${cfg.dataDir}/storage/app" = dir "0750";
        "${cfg.dataDir}/storage/app/public" = dir "0750";
        "${cfg.dataDir}/storage/app/private" = dir "0700";
        "${cfg.dataDir}/storage/framework" = dir "0700";
        "${cfg.dataDir}/storage/framework/cache" = dir "0700";
        "${cfg.dataDir}/storage/framework/cache/data" = dir "0700";
        "${cfg.dataDir}/storage/framework/sessions" = dir "0700";
        "${cfg.dataDir}/storage/framework/views" = dir "0700";
        "${cfg.dataDir}/storage/logs" = dir "0700";
      };

    systemd.services.calendar-setup = {
      description = "Calendar: write .env, migrate database, build caches";
      wantedBy = [ "multi-user.target" ];
      after = lib.optional localDatabase "postgresql.target";
      requires = lib.optional localDatabase "postgresql.target";
      restartTriggers = [
        package
        envFile
      ];

      serviceConfig = {
        Type = "oneshot";
        RemainAfterExit = true;
        User = cfg.user;
        Group = cfg.group;
        WorkingDirectory = appDir;
        UMask = "0077";
        LoadCredential = lib.mapAttrsToList (name: file: "${name}:${file}") credentials;
      };

      script = ''
        set -euo pipefail

        esc() {
          local v=$1
          v=''${v//\\/\\\\}
          v=''${v//\"/\\\"}
          v=''${v//\$/\\\$}
          v=''${v//$'\n'/\\n}
          printf '"%s"' "$v"
        }

        cred() { cat "$CREDENTIALS_DIRECTORY/$1"; }

        ${
          if cfg.appKeyFile != null then
            "key=$(cred app-key)"
          else
            ''
              if [[ ! -s ${cfg.dataDir}/app-key ]]; then
                echo "base64:$(head -c 32 /dev/urandom | base64)" > ${cfg.dataDir}/app-key
              fi
              key=$(< ${cfg.dataDir}/app-key)
            ''
        }

        {
          cat ${envFile}
          echo "APP_KEY=$(esc "$key")"
          ${lib.optionalString (
            cfg.oidc.clientSecretFile != null
          ) ''echo "OIDC_CLIENT_SECRET=$(esc "$(cred oidc-client-secret)")"''}
          ${lib.optionalString (
            cfg.database.passwordFile != null
          ) ''echo "DB_PASSWORD=$(esc "$(cred db-password)")"''}
          ${lib.optionalString (cfg.environmentFile != null) "cred environment"}
        } > ${cfg.dataDir}/.env.new
        mv ${cfg.dataDir}/.env.new ${cfg.dataDir}/.env

        # Caches der vorigen Version verwerfen
        rm -f ${cfg.dataDir}/cache/*.php
        find ${cfg.dataDir}/storage/framework/views -type f -delete

        ${artisan} migrate --force --no-interaction
        ${artisan} optimize --no-interaction
      '';
    };

    services.phpfpm.pools.calendar = {
      inherit (cfg) user group;
      phpPackage = php;
      phpOptions = {
        upload_max_filesize = "16M";
        post_max_size = "16M";
        memory_limit = "256M";
      };
      settings = {
        "listen.owner" = config.services.nginx.user;
        "listen.group" = config.services.nginx.group;
        "pm" = "dynamic";
        "pm.max_children" = 16;
        "pm.start_servers" = 2;
        "pm.min_spare_servers" = 2;
        "pm.max_spare_servers" = 4;
        "pm.max_requests" = 500;
        "catch_workers_output" = true;
      }
      // cfg.poolSettings;
    };

    systemd.services.phpfpm-calendar = {
      after = [ "calendar-setup.service" ];
      requires = [ "calendar-setup.service" ];
      restartTriggers = [ package ];
    };

    # Synchronisation der Kalender und Aufräumen (routes/console.php)
    systemd.services.calendar-scheduler = {
      description = "Calendar: scheduler";
      after = [ "calendar-setup.service" ];
      requires = [ "calendar-setup.service" ];
      serviceConfig = {
        Type = "oneshot";
        User = cfg.user;
        Group = cfg.group;
        WorkingDirectory = appDir;
        ExecStart = "${artisan} schedule:run --no-interaction";
      };
    };

    systemd.timers.calendar-scheduler = {
      wantedBy = [ "timers.target" ];
      timerConfig.OnCalendar = "minutely";
    };

    services.nginx = {
      enable = true;
      virtualHosts.${cfg.hostName} = lib.mkMerge [
        cfg.nginx
        {
          root = lib.mkForce "${appDir}/public";
          extraConfig = ''
            index index.php;
            client_max_body_size 16m;
          '';
          locations."/".tryFiles = "$uri $uri/ /index.php?$query_string";
          locations."= /index.php".extraConfig = ''
            fastcgi_pass unix:${config.services.phpfpm.pools.calendar.socket};
            include ${config.services.nginx.package}/conf/fastcgi.conf;
          '';
          locations."/build/".extraConfig = ''
            expires 1y;
            add_header Cache-Control "public, immutable";
          '';
        }
      ];
    };
  };
}
