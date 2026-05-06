<#
.SYNOPSIS
  Εγκαθιστά dependencies (composer) και δημιουργεί zip του plugin με έτοιμο vendor/ — χωρίς Composer στον server.

.EXAMPLE
  .\scripts\build-release.ps1

.EXAMPLE
  $env:INVENTIO_PHP = "C:\Users\YOU\AppData\Roaming\Local\lightning-services\php-8.5.1+1\bin\win64\php.exe"
  .\scripts\build-release.ps1
#>

$ErrorActionPreference = 'Stop'
$PluginRoot = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $PluginRoot

function Resolve-PhpExe {
	if ($env:INVENTIO_PHP -and (Test-Path -LiteralPath $env:INVENTIO_PHP)) {
		return $env:INVENTIO_PHP
	}
	$cmd = Get-Command php -ErrorAction SilentlyContinue
	if ($cmd -and $cmd.Source) {
		return $cmd.Source
	}
	throw @"
Δεν βρέθηκε php.exe. Ορίστε πριν την εκτέλεση:
  `$env:INVENTIO_PHP = 'C:\...\php.exe'
ή προσθέστε το PHP στο PATH.
"@
}

function Resolve-Composer {
	$localPhar = Join-Path $PluginRoot 'composer.phar'
	if (Test-Path -LiteralPath $localPhar) {
		return @{ Mode = 'phar'; Path = $localPhar }
	}
	$c = Get-Command composer -ErrorAction SilentlyContinue
	if ($c -and $c.Source) {
		return @{ Mode = 'exe'; Path = $c.Source }
	}
	throw @"
Χρειάζεται composer.phar στον φάκελο του plugin ή η εντολή composer στο PATH.
Λήψη: https://getcomposer.org/download/
"@
}

$php = Resolve-PhpExe
$composer = Resolve-Composer

Write-Host "PHP: $php"

if (-not (Test-Path (Join-Path $PluginRoot 'composer.lock'))) {
	Write-Host 'Δεν υπάρχει composer.lock — τρέχω composer update (δημιουργεί lock)...'
	if ($composer.Mode -eq 'phar') {
		& $php $composer.Path update --no-dev --optimize-autoloader --no-interaction
	} else {
		& $composer.Path update --no-dev --optimize-autoloader --no-interaction
	}
} else {
	Write-Host 'Τρέχω composer install από lock...'
	if ($composer.Mode -eq 'phar') {
		& $php $composer.Path install --no-dev --optimize-autoloader --no-interaction
	} else {
		& $composer.Path install --no-dev --optimize-autoloader --no-interaction
	}
}

if (-not (Test-Path (Join-Path $PluginRoot 'vendor\autoload.php'))) {
	throw 'Αποτυχία: λείπει vendor/autoload.php μετά το Composer.'
}

$versionLine = Select-String -Path (Join-Path $PluginRoot 'inventio-um-ai-chat.php') -Pattern '^\s*\*\s*Version:\s*([\d.]+)' | Select-Object -First 1
$ver = if ($versionLine) { $versionLine.Matches.Groups[1].Value } else { 'dev' }

$dist = Join-Path $PluginRoot 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$zipName = "inventio-um-ai-chat-$ver.zip"
$zipPath = Join-Path $dist $zipName

if (Test-Path -LiteralPath $zipPath) {
	Remove-Item -LiteralPath $zipPath -Force
}

$staging   = Join-Path $env:TEMP ("inventio-um-ai-build-" + [Guid]::NewGuid().ToString())
$leaf      = Split-Path $PluginRoot -Leaf
$stageRoot = Join-Path $staging $leaf
New-Item -ItemType Directory -Force -Path $stageRoot | Out-Null
& robocopy.exe $PluginRoot $stageRoot /E /XD .git dist /NFL /NDL /NJH /NJS /NP | Out-Null
$robocode = $LASTEXITCODE
if ($robocode -ge 8) {
	Remove-Item -LiteralPath $staging -Recurse -Force -ErrorAction SilentlyContinue
	throw "Αποτυχία αντιγραφής (robocopy κωδικός $robocode)."
}

try {
	Compress-Archive -Path $stageRoot -DestinationPath $zipPath -CompressionLevel Optimal -Force
} finally {
	Remove-Item -LiteralPath $staging -Recurse -Force -ErrorAction SilentlyContinue
}

Write-Host ""
Write-Host "Έτοιμο: $zipPath"
Write-Host "Ανεβάστε αυτό το zip στο WordPress (Plugins — Ανέβασμα) ή αποσυμπιέστε σε wp-content/plugins/"
Write-Host "Ο φάκελος μέσα στο zip περιέχει ήδη vendor/ — δεν χρειάζεται Composer στον server."
