# Change Log

## 2026-12-25 (2)

- [BUGFIX] `server-bin/server-backup-sbom.sh`, `server-backup-files.sh`: Dateinamen enthielten `PROJECT_NAME` unsanitisiert — ein Wert wie `DVL-Sachsen | LIVE` (Leerzeichen, `|`) landete 1:1 im Dateinamen. `server-backup.sh` sanitisiert bereits per `PROJECT_NAME_SAFE=$(echo "$PROJECT_NAME" | tr -c 'A-Za-z0-9._-' '_')` — beide anderen Skripte jetzt auf denselben Mechanismus angeglichen.

## 2026-12-25

- [BUGFIX] `server-bin/server-backup.sh`, `server-backup-files.sh`, `server-backup-sbom.sh`: TYPO3-Versionserkennung nutzte `sed -E`, das auf dem Mittwald-Server nicht unterstützt wird (ältere GNU-sed-Variante, kennt nur `-r`) — in Kombination mit `set -e` brach dadurch das komplette Script ab, bevor überhaupt ein Backup/SBOM geschrieben wurde. Betraf vermutlich DB-Backup, Datei-Backup und SBOM-Erzeugung gleichermaßen, seit dem Mittwald-Umzug unbemerkt. `-E` → `-r` in allen drei Skripten (Original-GNU-sed-Flag, überall vorhanden, wo auch `-E` vorkommt). Aufgetreten in K00101 DVL-Sachsen
- [FEATURE] `src/tasks/sbom.php`: `deploy:generate_sbom` liest `PROJECT_NAME` jetzt aus der bereits verlinkten `release_path/.env` und reicht es per `-n` an `server-backup-sbom.sh` durch, statt auf den hartcodierten Platzhalter `TYPO3-v14` zurückzufallen (führte zu doppelten `TYPO3-v14_TYPO3-v14`-Dateinamen). Bewusst nicht über eine zusätzliche `bin/.env`-Datei gelöst — die liegt eine Ebene über `deploy_path` und kann bei mehreren Umgebungen desselben Kundenaccounts nicht sicher einen einzelnen Projektnamen halten, während `release_path/.env` zu diesem Zeitpunkt im Flow (nach `deploy:shared`) bereits korrekt pro Umgebung verlinkt ist

## 2026-12-23

- [BUGFIX] `src/tasks/config.php`: `deploy:sync_shared_config` scheiterte mit `cp: ... Permission denied` an jedem Deploy, sobald `shared/config/system/settings.php` manuell auf `0444` (read-only, auch für den Owner) gehärtet wurde — `cp` kann eine bestehende Datei nicht überschreiben, wenn der Owner selbst kein Schreibrecht hat, unabhängig von Verzeichnisrechten. Jetzt vor dem `cp` `chmod u+w` auf die Zieldatei (falls vorhanden), danach `chmod 0444` zum erneuten Härten — Schutz vor Laufzeit-Schreibzugriffen (z. B. über das Install Tool) bleibt zwischen Deploys bestehen, der automatische Sync funktioniert trotzdem. Aufgetreten in K00101 DVL-Sachsen (Mittwald-Production, `settings.php` am 21.12.2026 beim Go-Live gehärtet)

## 2026-12-14

- [BUGFIX] `src/provider/mittwald.php`: Kommentar behauptete "the file-count guard just reports", `file_count_check_enabled` wurde aber nie auf `false` gesetzt (anders als `1blu.php`) — der globale Default (`config.php`) bleibt `true`, `deploy:check_file_count` wirft dadurch bei Überschreitung des IONOS-Default-Limits (262.144 Dateien) eine harte Exception und bricht den Deploy ab, obwohl Mittwald kein solches Limit hat. Jetzt analog zu `1blu.php` explizit deaktiviert. Aufgetreten in K00129 Muldenland (Production-Deploy brach an diesem Check ab).

## 2026-12-02

- [BUGFIX] `src/tasks/htaccess.php`: `deploy:htaccess` erkannte eine Stage-Umgebung bisher per `deploy_path`-Substring-Suche (`relaunch.`/`stage.`/`staging.`/`beta.`) — brach auf Hostern, deren `deploy_path` keinen Domainbezug hat (z. B. Mittwalds projektgebundene Pfade wie `/home/p-xxxxx/html/custom-php-p-xxxxx-yyyyy`): die Erkennung schlug fehl, der Basic-Auth-Block wurde fälschlich übersprungen, Stage blieb unprotected. Jetzt per `typo3_context` (je Host bereits korrekt in `.hosts.yml` gesetzt, z. B. `Production/Staging`) erkannt — hosterunabhängig. Aufgetreten in K00101 DVL-Sachsen nach dem Umzug der Stage-Umgebung auf Mittwald.

## 2026-11-27

- [BUGFIX] `src/flow.php`: `after('deploy:failed', ...)` crashte mit einer sekundären, uncaught `release_path`-Exception, wenn der Deploy bereits **vor** `deploy:release` fehlschlug (z. B. durch `git-drift:check`, das bei Server-Drift bewusst abbricht) — der `release`-Symlink existiert dann noch nicht, und Deployer-Core wirft beim Auflösen von `{{release_path}}`. Das verdeckte im GitHub-Actions-Log die eigentliche Fehlermeldung (hier: der Drift-Report) und ließ `invoke('deploy:unlock')` ungelaufen. Jetzt per try/catch abgefangen; `deploy:unlock` läuft garantiert in jedem `deploy:failed`-Fall. Aufgetreten in K00101 DVL-Sachsen (Change `sync-sachsenblueht-form-drift`, 27.11.2026)

## 2026-11-17

- c0173b9 [BUGFIX] `src/tasks/composer.php`: Der "Special check" für Alfahosting (`composer --version`) in `composer:detect_path` läuft jetzt in try/catch — auf Hostern, bei denen `composer` nur ein interaktiver Bash-Alias ist (beobachtet auf 1blu), konnte schon der Start der nicht-interaktiven SSH-Login-Shell crashen (`bwrap: Can't find source path /run/user/<uid>/crontabs`) und riss dadurch den kompletten Deploy vor `deploy:symlink` ab, statt sauber auf die bestehende `{{php}} composer.phar`-Fallback-Kette zurückzufallen. Betrifft potenziell jeden Host, auf dem `composer` kein echtes PATH-Binary ist.

## 2026-10-07

- 242fd92 [BUGFIX] `.github/workflows/packagist-update.yml`: `mnavarrocarter/packagist-update`-Action durch direkten `curl`-Aufruf auf die Packagist-`update-package`-API ersetzt — die Action schickt als `repository.url` immer die Packagist-Paketseite (`https://packagist.org/packages/...`) statt der tatsächlichen GitHub-Repo-URL, worauf Packagist jeden Request mit `403` ablehnt (offenes, ungefixtes Upstream-Issue [#2](https://github.com/mnavarrocarter/packagist-update/issues/2))
- 402db23 [BUGFIX] Vorstufe dazu: Action-Versions-Pin von `@v1.0` (existiert nicht) auf `@v1.0.0` korrigiert — davor scheiterte jeder Lauf seit dem allerersten (02.08.2026) schon am Auflösen der Action, bevor überhaupt ein API-Call erfolgte
- [TASK] `PACKAGIST_TOKEN`-Repo-Secret war 2 Monate alt und ungültig; neu mit dem Packagist-Safe-Token gesetzt (zuvor versehentlich unter Secret-Namen `MEINTOKEN` abgelegt, dort wieder gelöscht) — Workflow-Lauf für Commit `9f31a37` danach grün, GitHub→Packagist-Sync damit erstmals tatsächlich verifiziert funktionierend

## 2026-10-06

- 4aa5bc1/5fd7f2e/45fb740 [FEATURE] Opt-in SBOM support: `tasks/sbom.php` (new, `after('deploy:setup_backups', ...)`) provisions a `sbom/` directory INSIDE `deploy_path` (sibling of `current`/`releases`/`shared` — not one level above like `backups/`/`bin/`, corrected after an initial bugfix) and uploads `server-backup-sbom.sh` (new in `server-bin/`) — disabled by default (`sbom_enabled` flag), since it additionally requires the consuming project to require `cyclonedx/cyclonedx-php-composer` itself. SBOM output path derives from `SERVER_PATH`/`NAS_PATH` instead of dedicated env vars, kept in sync across `server-backup-sbom.sh`/`nas-pull.sh`. `config.php`: `/sbom` added to the never-rsync exclude list alongside `/backups`/`/bin`. `server-bin/nas-pull.sh` updated with a third `NAS_PULL_MODE=sbom`. README updated accordingly. Driven by a consuming project's NIS-2 SBOM-documentation tooling.
- a7bef4d [FEATURE] `deploy:generate_sbom` (new task, `after('deploy:setup_sbom', ...)`): runs `server-backup-sbom.sh -r {{release_path}} -o sbom/` right during the deploy itself, pinned to the about-to-go-live release — a periodic SBOM cron no longer makes sense once this runs on every deploy; only the NAS-pull cron stays needed to fetch the resulting SBOM file (`server-backup-sbom.sh` itself stays independently runnable for an ad hoc snapshot outside a deploy).

## 2026-08-02

- 7f8036d [TASK] GitHub-Actions-Workflow `.github/workflows/packagist-update.yml`: stößt bei jedem Push auf `main` sowie bei jedem Tag-Push automatisch ein Re-Scan auf packagist.org an (`mnavarrocarter/packagist-update`-Action, Secret `PACKAGIST_TOKEN`), damit `packagist.org/packages/dmfh/typo3-deployer` neue Releases ohne Wartezeit auf den periodischen Crawl übernimmt — lief tatsächlich von Anfang an fehlerhaft (siehe Korrekturen 2026-10-07), am 2026-10-06 nur fälschlich als funktionierend angenommen, weil Packagist unabhängig davon trotzdem aktuell war
- b1f8501 [TASK] `CLAUDE.md` mit Architektur-Leitfaden für Claude Code ergänzt: Library-Charakter (kein Build/Test/Lint hier), Drei-Schichten-Aufbau (Kern/Provider-Profile/Projekt), Entry-Point- und Ladereihenfolge, Deploy-Flow mit kritisch/Best-Effort-Split, Hybrid-Verzeichnisstrategie, Zwei-Achsen-PHP-Aufruf, `composer_install_on_server`, `server-bin/`-Vertrag, Editier-Konventionen
- 67c8c60 [TASK] Deployer 8 zulassen (`deployer/deployer` auf `^7.3 || ^8.0`), Paketbeschreibung auf „Deployer 7/8"
- fe71e89 [FEATURE] Build-Strategie-Flag `composer_install_on_server` (Default `false`): `deploy:composer` ist ein sauberer No-op, solange das Flag nicht gesetzt ist — so bleibt die Deploy-Task-Liste über Prebuilt-vendor- und Server-Composer-Projekte hinweg statisch; Doku `docs/BUILD-STRATEGY.md` (Flag, vendor/-rsync-Kopplung, recipe-agnostischer Frontend-Build) + Client-Name aus `config.php`-Kommentar entfernt
- 9ed777f [FEATURE] Drift-Schutz gegen TYPO3-Core-Änderungen: `typo3:preflight` (prüft Min-Major + Existenz der benötigten CLI-Kommandos), kritisch/Best-Effort-Split im Flow (Schema-Update kritisch), toter `upgrade:prepare` entfernt, `COMPATIBILITY.md` mit Versionierungs-Vertrag + Major-Upgrade-Checkliste
- 44fbc00 [TASK] Lokalen `Projektdateien/`-Arbeitsnotiz-Ordner via `.gitignore` ausschließen

## 2026-08-01

- 51a2d56 [FEATURE] Initiales geteiltes TYPO3-Deployer-Recipe (Deployer 7): generalisierter Kern (config, flow, tasks), Alfahosting-Provider-Profil, `server-bin/`-Backup-Skripte, Composer-Paket + MIT-Lizenz + README
- 0abc040 [FEATURE] PHP-Achse `php_flags` (Binary getrennt von Provider-Flags, z. B. Strato-CGI `register_argc_argv`) + Provider-Profile für alle sieben Hoster (hosteurope, strato, ionos, 1blu, allinkl); Firmen-Autor in `composer.json`