<?php

declare(strict_types=1);

namespace Deployer;

// Composer management (ensure/detect/install)

// ============================================================================
// COMPOSER MANAGEMENT
// ============================================================================

desc('Ensure composer.phar exists and is valid');
task('composer:ensure', function () {
	$sharedComposer = get('deploy_path') . '/shared/composer.phar';

	writeln("<comment>🔍 Checking composer.phar in shared directory...</comment>");

	// Prüfe ob Datei existiert und nicht leer ist.
	//
	// In try/catch: dasselbe 1blu-Symptom wie in composer:detect_path weiter unten
	// (siehe Kommentar dort) - der Login-Shell-Start dieser SSH-Session kann crashen
	// (z.B. "bwrap: Can't find source path /run/user/<uid>/crontabs"), wenn parallel
	// ein zweiter Deploy denselben Account ein-/ausloggt (Stage und Production teilen
	// sich bei manchen Hostern einen Account). Ein einmaliger Retry reicht i.d.R., weil
	// die Race transient ist.
	try {
		$checkResult = run("if [ -f $sharedComposer ] && [ -s $sharedComposer ]; then echo 'EXISTS'; else echo 'MISSING'; fi");
	} catch (\Exception $e) {
		writeln("<comment>  ⚠ Check crashed (" . $e->getMessage() . ") - retrying once...</comment>");
		$checkResult = run("if [ -f $sharedComposer ] && [ -s $sharedComposer ]; then echo 'EXISTS'; else echo 'MISSING'; fi");
	}

	if (trim($checkResult) === 'MISSING') {
		writeln("<comment>📥 composer.phar missing or empty, downloading...</comment>");

		// Stelle sicher dass shared-Verzeichnis existiert
		run("mkdir -p " . get('deploy_path') . '/shared');

		// Lade composer.phar herunter
		run("cd " . get('deploy_path') . '/shared && wget -O composer.phar https://getcomposer.org/download/latest-stable/composer.phar 2>&1');
		run("chmod +x $sharedComposer");

		// Verifiziere Download
		$php = get('php');
		$versionCheck = run("$php $sharedComposer --version 2>&1 || echo 'FAILED'");

		if (strpos($versionCheck, 'Composer') !== false) {
			writeln("<info>✓ composer.phar successfully downloaded and verified!</info>");
		} else {
			throw new \Exception("Failed to download or verify composer.phar: " . $versionCheck);
		}
	} else {
		// Prüfe ob die existierende composer.phar funktioniert
		$php = get('php');
		$versionCheck = run("$php $sharedComposer --version 2>&1 || echo 'FAILED'");

		if (strpos($versionCheck, 'Composer') !== false) {
			writeln("<info>✓ composer.phar exists and is working</info>");
		} else {
			writeln("<comment>⚠ composer.phar exists but is not working, re-downloading...</comment>");
			run("cd " . get('deploy_path') . '/shared && wget -O composer.phar https://getcomposer.org/download/latest-stable/composer.phar 2>&1');
			run("chmod +x $sharedComposer");
			writeln("<info>✓ composer.phar re-downloaded</info>");
		}
	}
});

// ============================================================================
// COMPOSER PATH DETECTION
// ============================================================================

desc('Detect available composer path');
task('composer:detect_path', function () {
	writeln("");
	writeln("<comment>🔍 Detecting composer installation...</comment>");

	// Spezial-Check: Teste composer im release_path Kontext (für Alfahosting)
	writeln("<comment>🎯 Special check: Testing 'composer' in release_path context...</comment>");
	$contextTest = run("cd {{release_path}} && (which composer 2>&1 || whereis composer 2>&1 || echo 'NOT_FOUND')");
	writeln("<comment>  Result: " . trim($contextTest) . "</comment>");

	// In try/catch: auf manchen Hosts (beobachtet auf 1blu) kann schon der Login-Shell-Start
	// dieses SSH-Aufrufs crashen (z.B. "bwrap: Can't find source path /run/user/<uid>/crontabs"),
	// wenn 'composer' nur ein Bash-Alias ist, das in der nicht-interaktiven Shell nicht existiert.
	// Ein solcher Crash darf nicht den ganzen Deploy abreißen - stattdessen als "nicht verfügbar"
	// werten und auf die {{php}} composer.phar-Kette weiter unten zurückfallen.
	try {
		$versionTest = run("cd {{release_path}} && (composer --version 2>&1 || echo 'FAILED')");
	} catch (\Exception $e) {
		writeln("<comment>  ⚠ 'composer --version' check crashed (" . $e->getMessage() . ") - treating as not available</comment>");
		$versionTest = 'FAILED';
	}
	writeln("<comment>  Version test: " . substr(trim($versionTest), 0, 100) . "</comment>");

	if (stripos($versionTest, 'composer') !== false && strpos($versionTest, 'FAILED') === false) {
		writeln("<info>✓ Found 'composer' command available in release_path context!</info>");
		set('composer_cmd', 'composer');
		set('composer_needs_cd', true); // Flag dass wir cd brauchen
		writeln("");
		return 'composer';
	}

	writeln("");

	// Diagnostics: Check shared composer.phar
	$sharedComposer = get('deploy_path') . '/shared/composer.phar';
	writeln("<comment>📋 Diagnostics for $sharedComposer:</comment>");

	$fileInfo = run("ls -lh $sharedComposer 2>&1 || echo 'FILE_NOT_FOUND'");
	writeln("<comment>  File info: " . trim($fileInfo) . "</comment>");

	if (strpos($fileInfo, 'FILE_NOT_FOUND') === false) {
		$fileType = run("file $sharedComposer 2>&1");
		writeln("<comment>  File type: " . trim($fileType) . "</comment>");

		$headOutput = run("head -c 50 $sharedComposer 2>&1 | od -c | head -3");
		writeln("<comment>  First bytes (octal dump):</comment>");
		writeln("<comment>  " . str_replace("\n", "\n  ", trim($headOutput)) . "</comment>");
	}

	writeln("");

	// Liste aller zu testenden Composer-Pfade.
	// {{php}}-gepinnte Varianten IMMER zuerst testen: manche Hoster (1blu) haben
	// eine alte PHP-Version als Default-Shebang/PATH-Eintrag für bare "php" -
	// würde die zuerst gefunden, liefe composer install unter der falschen
	// PHP-Version und composer.lock (gelockt für die projekteigene PHP-Version)
	// gilt dann fälschlich als "nicht kompatibel".
	$composerPaths = [
		'{{php}} {{deploy_path}}/shared/composer.phar',
		'{{php}} {{release_path}}/composer.phar',
		'{{php}} {{deploy_path}}/composer.phar',
		'composer',
		'/usr/local/bin/composer',
		'/usr/bin/composer',
		'php {{deploy_path}}/shared/composer.phar',
		'php {{release_path}}/composer.phar',
		'php {{deploy_path}}/composer.phar',
	];

	$allResults = [];

	foreach ($composerPaths as $path) {
		$testCmd = str_replace(
			['{{deploy_path}}', '{{release_path}}', '{{php}}'],
			[get('deploy_path'), get('release_path'), get('php')],
			$path
		);

		writeln("<comment>  Testing: $testCmd</comment>");

		$result = run("($testCmd --version 2>&1 || echo '__FAILED__') | head -20");

		$rawOutput = substr(str_replace(["\n", "\r"], [" | ", ""], $result), 0, 100);
		writeln("<comment>  RAW: $rawOutput</comment>");

		if (trim($result) === '') {
			writeln("<comment>  ✗ Empty output</comment>");
			$allResults[] = "Path: $path\nResult: EMPTY";
			continue;
		}

		$allResults[] = "Path: $path\nResult: " . substr($result, 0, 150);

		if (strpos($result, '__FAILED__') !== false) {
			writeln("<comment>  ✗ Failed</comment>");
			continue;
		}

		if (stripos($result, 'composer') !== false) {
			set('composer_cmd', $path);
			writeln("");
			writeln("<info>✓ Composer found!</info>");
			writeln("<info>  Using: $path</info>");
			writeln("");
			return $path;
		}

		writeln("<comment>  ✗ Invalid</comment>");
	}

	writeln("");
	writeln("<e>❌ Could not find composer!</e>");
	writeln("");
	for ($i = 0; $i < min(4, count($allResults)); $i++) {
		writeln("<comment>" . str_replace("\n", "\n  ", $allResults[$i]) . "</comment>");
	}

	throw new \Exception("Composer not found");
});

// ============================================================================
// COMPOSER INSTALL WITH AUTO-DETECTION
// ============================================================================

desc('Install composer dependencies');
task('composer:install', function () {
	// Stelle sicher dass composer.phar existiert
	invoke('composer:ensure');

	// Composer-Pfad ermitteln falls noch nicht geschehen
	if (!has('composer_cmd')) {
		writeln("<comment>Composer path not set, detecting...</comment>");
		invoke('composer:detect_path');
	}

	$composerCmd = get('composer_cmd');
	$needsCd = has('composer_needs_cd') && get('composer_needs_cd');

	writeln("<comment>📦 Installing dependencies with: $composerCmd</comment>");
	if ($needsCd) {
		writeln("<comment>   (using cd context)</comment>");
	}

	// Composer install ausführen
	try {
		if ($needsCd || $composerCmd === 'composer') {
			// Bei 'composer' command immer cd nutzen
			$result = run('cd {{release_path}} && ' . $composerCmd . ' install --no-dev --optimize-autoloader --no-interaction --no-scripts 2>&1');
		} else {
			// Bei absoluten Pfaden kein cd nötig
			$result = run('cd {{release_path}} && ' . $composerCmd . ' install --no-dev --optimize-autoloader --no-interaction --no-scripts 2>&1');
		}
		writeln('<info>✓ Composer dependencies installed successfully</info>');
	} catch (\Exception $e) {
		writeln('<e>❌ Composer install failed!</e>');
		writeln('<e>Error: ' . $e->getMessage() . '</e>');
		throw $e;
	}
});

desc('Update TYPO3 to latest patch version');
task('composer:update_typo3', function () {
	// Stelle sicher dass composer.phar existiert
	invoke('composer:ensure');

	// Composer-Pfad ermitteln falls noch nicht geschehen
	if (!has('composer_cmd')) {
		writeln("<comment>Composer path not set, detecting...</comment>");
		invoke('composer:detect_path');
	}

	$composerCmd = get('composer_cmd');

	writeln("<comment>🔄 Updating TYPO3 to latest patch version...</comment>");

	try {
		$result = run('cd {{release_path}} && ' . $composerCmd . ' update typo3/cms-* -W --no-dev --optimize-autoloader --no-interaction --no-scripts 2>&1');

		// Zeige welche TYPO3 Version installiert wurde
		$version = run('cd {{release_path}} && ' . $composerCmd . ' show typo3/cms-core | grep "versions" | awk \'{print $3}\'');
		writeln("<info>✓ TYPO3 updated to version: $version</info>");
	} catch (\Exception $e) {
		writeln('<e>❌ TYPO3 update failed!</e>');
		writeln('<e>Error: ' . $e->getMessage() . '</e>');
		throw $e;
	}
});

// ============================================================================
// DEPLOY-FLOW WRAPPER
// ============================================================================

// Flag-gated at runtime so the deploy task list can be static: composer:install
// only runs when the project opted into server-side composer. Default projects
// (prebuilt vendor/ via CI, or Strato without a PHP CLI) skip it cleanly.
desc('Install composer dependencies on the server (only if composer_install_on_server=true)');
task('deploy:composer', function () {
	if (!get('composer_install_on_server')) {
		writeln('<comment>↷ composer_install_on_server=false → skipping server composer (prebuilt vendor/)</comment>');
		return;
	}

	writeln('<comment>📦 composer_install_on_server=true → installing dependencies on server...</comment>');
	invoke('composer:install');
});

// ============================================================================
// UTILITY TASKS
// ============================================================================

desc('Show detected composer path');
task('composer:show_path', function () {
	invoke('composer:detect_path');
});
