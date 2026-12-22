{
  lib,
  php86,
  nodejs_24,
  fetchNpmDeps,
  npmHooks,
  version ? "0.1.0",
  # Beschreibbare Daten (storage/, bootstrap/cache, .env) liegen außerhalb des Stores
  dataDir ? "/var/lib/calendar",
  # Eigenes Farbschema statt resources/css/theme.css.example
  theme ? null,
  # Instanzspezifische Dateien in public/, z. B. { "logo.svg" = ./logo.svg; }
  publicFiles ? { },
}:

let
  php = php86;
  root = ../.;
in
php.buildComposerProject2 (finalAttrs: {
  pname = "calendar";
  inherit version;

  src = lib.fileset.toSource {
    inherit root;
    fileset = lib.fileset.difference root (
      lib.fileset.unions (
        map lib.fileset.maybeMissing [
          ../.github
          ../flake.lock
          ../flake.nix
          ../nix
          ../node_modules
          ../public/build
          ../public/hot
          ../testenv
          ../tests
          ../vendor
          ../.env
          ../.env.testenv
          ../phpstan.neon
          ../phpunit.xml
        ]
      )
    );
  };

  vendorHash = "sha256-SHusbn7vRDP/hNA7//B8I0RWw4Z/AwhVf+UgWS+xRbg=";

  npmDeps = fetchNpmDeps {
    name = "calendar-npm-deps";
    src = lib.fileset.toSource {
      inherit root;
      fileset = lib.fileset.unions [
        ../package.json
        ../package-lock.json
      ];
    };
    hash = "sha256-TVKi6Agwk0TxJv3StKsPo8Pt3/kJfyXy0oBc5s/ggXQ=";
  };

  nativeBuildInputs = [
    nodejs_24
    npmHooks.npmConfigHook
  ];

  # vendor/ ist hier schon vorhanden (Flux-CSS wird von Vite eingebunden)
  postBuild = ''
    ${lib.optionalString (theme != null) "install -m644 ${theme} resources/css/theme.css"}
    npm run build
    rm -rf node_modules
  '';

  postInstall = ''
    app=$out/share/php/calendar

    ${lib.concatStrings (
      lib.mapAttrsToList (name: file: ''
        install -Dm644 ${file} "$app/public/${name}"
      '') publicFiles
    )}

    rm -rf "$app/storage" "$app/bootstrap/cache" "$app/public/storage" "$app/.env"
    ln -s ${dataDir}/storage "$app/storage"
    ln -s ${dataDir}/cache "$app/bootstrap/cache"
    ln -s ${dataDir}/storage/app/public "$app/public/storage"
    ln -s ${dataDir}/.env "$app/.env"
  '';

  passthru = {
    inherit php;
    appDir = "${finalAttrs.finalPackage}/share/php/calendar";
  };

  meta = {
    description = "Calendar display for groups with Nextcloud CalDAV sync, locations, maps and embedding";
    license = lib.licenses.eupl12;
    platforms = lib.platforms.linux;
  };
})
