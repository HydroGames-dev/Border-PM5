<#
Border-PM5 setup for Windows: installs everything needed and starts a test server with the plugin.
Run setup.cmd (double-click it, or run it from a terminal), which runs this script.

 1. Downloads the PHP binary PocketMine-MP servers need (with all its extensions).
 2. Downloads the latest Axolotl-PM (PocketMine-MP.phar).
 3. Builds Border-PM5.phar from this folder and puts it in the server's plugins folder.
 4. Starts the server. Join it with Minecraft at localhost, port 19132.

Everything is installed in the .server folder (ignored by git), so nothing is installed system-wide.
Running it again reuses what is already there and rebuilds the plugin.

Usage: setup.cmd [options]
  -NoStart             Install and build only, don't start the server.
  -Update              Download the latest Axolotl-PM and PHP binary again.
  -Dev                 Also install Composer and the development tools, then run PHPStan and PHPUnit.
  -PhpVersion <x>      PHP version of the downloaded binary (default: 8.4).
  -Php <path>          Use this PHP binary instead of downloading one (it needs PocketMine-MP's extensions).
  -Dir <path>          Where to install the server (default: .server in this folder).
  -Help                Show this help.

For Linux and macOS, use setup.sh instead.
#>
param(
	[switch]$NoStart,
	[switch]$Update,
	[switch]$Dev,
	[string]$PhpVersion = "8.4",
	[string]$Php = "",
	[string]$Dir = "",
	[switch]$Help
)

Set-StrictMode -Version 2
$ErrorActionPreference = "Stop"
#the progress bar makes downloads very slow in Windows PowerShell
$ProgressPreference = "SilentlyContinue"
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

$Root = $PSScriptRoot
$ServerUrl = "https://github.com/axolotl-pm/PocketMine-MP/releases/latest/download/PocketMine-MP.phar"
$PhpRepo = "axolotl-pm/PHP-Binaries"
$ComposerInstallerUrl = "https://getcomposer.org/installer"
$ComposerSignatureUrl = "https://composer.github.io/installer.sig"
$VcRedistUrl = "https://aka.ms/vs/17/release/vc_redist.x64.exe"

function Step([string]$Message) { Write-Host "==> $Message" -ForegroundColor Green }
function Note([string]$Message) { Write-Host "    $Message" }
function Warn([string]$Message) { Write-Host "warning: $Message" -ForegroundColor Yellow }
function Fail([string]$Message) {
	Write-Host "error: $Message" -ForegroundColor Red
	exit 1
}

if ($Help) {
	$lines = (Get-Content -Path $PSCommandPath)
	$end = [Array]::IndexOf($lines, "#>")
	$lines[1..($end - 1)] | ForEach-Object { Write-Host $_ }
	exit 0
}
if ($PhpVersion -notmatch '^\d+\.\d+$') { Fail "-PhpVersion must look like 8.4" }

# Runs a program (like php.exe) and fails if it doesn't succeed. Its errors are shown, not turned into exceptions.
function Run([string]$What) {
	$program = $args[0]
	$arguments = @($args | Select-Object -Skip 1)
	$previous = $ErrorActionPreference
	$ErrorActionPreference = "Continue"
	try {
		& $program @arguments
		$status = $LASTEXITCODE
	} finally {
		$ErrorActionPreference = $previous
	}
	if ($status -ne 0) { Fail "$What failed (exit code $status)" }
}

# Downloads a URL to a file, with retries. Uses GITHUB_TOKEN for GitHub API requests when it is set (in CI).
function Get-Headers([string]$Url) {
	$headers = @{}
	if ($env:GITHUB_TOKEN -and $Url.StartsWith("https://api.github.com/")) {
		$headers["Authorization"] = "Bearer $env:GITHUB_TOKEN"
	}
	return $headers
}

function Download([string]$Url, [string]$Output) {
	for ($attempt = 1; ; $attempt++) {
		try {
			Invoke-WebRequest -Uri $Url -OutFile $Output -Headers (Get-Headers $Url) -UseBasicParsing
			return
		} catch {
			if ($attempt -ge 3) { Fail "could not download $Url ($($_.Exception.Message))" }
			Start-Sleep -Seconds 2
		}
	}
}

if ($Dir -eq "") { $Dir = Join-Path $Root ".server" }
New-Item -ItemType Directory -Force -Path $Dir | Out-Null
$ServerDir = (Resolve-Path $Dir).Path
#a temporary folder on the same drive, so folders can be moved out of it
$Tmp = Join-Path $ServerDir ".setup-tmp"
if (Test-Path $Tmp) { Remove-Item -Recurse -Force $Tmp }
New-Item -ItemType Directory -Path $Tmp | Out-Null

function Show-Path([string]$Path) {
	if ($Path.StartsWith("$Root\")) { return $Path.Substring($Root.Length + 1) }
	return $Path
}

# --- 1. PHP binary -------------------------------------------------------------------------------------

# Returns the download URL of the PHP binary for Windows.
function Find-PhpDownload {
	$tag = "pm5-php-$PhpVersion-latest"
	$release = $null
	try {
		$api = "https://api.github.com/repos/$PhpRepo/releases/tags/$tag"
		$release = Invoke-RestMethod -Uri $api -Headers (Get-Headers $api) -UseBasicParsing
	} catch {
		#the GitHub API can be rate limited: fall back to the usual file name below
	}
	if ($null -ne $release) {
		$assets = @($release.assets)
		$asset = $assets | Where-Object {
			$_.name -match 'Windows-(x64|x86_64|amd64)' -and $_.name -like "*.zip" -and $_.name -notmatch 'debug|symbols'
		} | Select-Object -First 1
		if ($null -ne $asset) { return $asset.browser_download_url }
		if ($assets.Count -gt 0) {
			Write-Host "Files in the $tag release:"
			$assets | ForEach-Object { Note $_.name }
			Fail "there is no PHP $PhpVersion binary for Windows. Try another -PhpVersion, or install PHP yourself and use -Php."
		}
	}
	return "https://github.com/$PhpRepo/releases/download/$tag/PHP-$PhpVersion-Windows-x64-PM5.zip"
}

function Install-Php {
	if (-not [Environment]::Is64BitOperatingSystem) { Fail "PocketMine-MP needs a 64-bit version of Windows." }
	Step "Downloading PHP $PhpVersion for Windows"
	$url = Find-PhpDownload
	Note $url
	$zip = Join-Path $Tmp "php.zip"
	Download $url $zip
	$extracted = Join-Path $Tmp "php"
	Expand-Archive -Path $zip -DestinationPath $extracted
	$exe = Get-ChildItem -Path $extracted -Recurse -Filter "php.exe" | Select-Object -First 1
	if ($null -eq $exe) { Fail "the download doesn't contain php.exe" }

	$bin = Join-Path $ServerDir "bin"
	if (Test-Path $bin) { Remove-Item -Recurse -Force $bin }
	if (Test-Path (Join-Path $extracted "bin\php\php.exe")) {
		Move-Item -Path (Join-Path $extracted "bin") -Destination $bin
	} else {
		New-Item -ItemType Directory -Path $bin | Out-Null
		Move-Item -Path $exe.DirectoryName -Destination (Join-Path $bin "php")
	}

	#point php.ini at the extensions here, wherever the server folder is
	$ext = Join-Path $bin "php\ext"
	$ini = Join-Path $bin "php\php.ini"
	if ((Test-Path $ext) -and (Test-Path $ini)) {
		$line = "extension_dir=`"$ext`""
		$content = @(Get-Content -Path $ini)
		if ($content -match '^extension_dir') {
			$content = $content -replace '^extension_dir=.*', $line.Replace('$', '$$')
		} else {
			$content += $line
		}
		Set-Content -Path $ini -Value $content -Encoding Ascii
	}
}

if ($Php -eq "") {
	$Php = Join-Path $ServerDir "bin\php\php.exe"
	if ((-not (Test-Path $Php)) -or $Update) {
		Install-Php
	} else {
		Step "Using the PHP binary in $(Show-Path $ServerDir)\bin (-Update downloads the latest)"
	}
	#the binary comes with its own php.ini; don't let a system one get in the way
	$env:PHPRC = ""
} else {
	$command = Get-Command $Php -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
	if ($null -eq $command) { Fail "the PHP binary given with -Php doesn't exist" }
	$Php = $command.Path
	Step "Using PHP from $Php"
}

$version = $null
$previous = $ErrorActionPreference
$ErrorActionPreference = "Continue"
try {
	$version = & $Php -r "echo PHP_VERSION;" 2> $null
	$status = $LASTEXITCODE
} catch {
	$status = -1
} finally {
	$ErrorActionPreference = $previous
}
if ($status -ne 0) {
	Write-Host "error: $Php doesn't run (exit code $status)." -ForegroundColor Red
	Write-Host "It needs the Microsoft Visual C++ Redistributable (x64). Install it from $VcRedistUrl, then run this again."
	Write-Host "If that doesn't help, run this with -Update to download PHP again."
	exit 1
}
Note "PHP $version"
$modules = & $Php -m
if (-not ($modules -contains "pmmpthread")) {
	Warn "this PHP doesn't have the extensions PocketMine-MP needs (like pmmpthread), so the server won't start with it."
	Warn "Run this script without -Php to download PocketMine-MP's PHP binary."
}

# --- 2. Axolotl-PM -------------------------------------------------------------------------------------

$serverPhar = Join-Path $ServerDir "PocketMine-MP.phar"
if ((-not (Test-Path $serverPhar)) -or $Update) {
	Step "Downloading the latest Axolotl-PM"
	Note $ServerUrl
	$download = Join-Path $Tmp "PocketMine-MP.phar"
	Download $ServerUrl $download
	Move-Item -Force -Path $download -Destination $serverPhar
} else {
	Step "Using the Axolotl-PM in $(Show-Path $ServerDir) (-Update downloads the latest)"
}

# --- 3. The plugin -------------------------------------------------------------------------------------

Step "Building Border-PM5.phar"
$plugins = Join-Path $ServerDir "plugins"
New-Item -ItemType Directory -Force -Path $plugins | Out-Null
Run "Building the plugin" $Php "-d" "phar.readonly=0" (Join-Path $Root "tools\build-phar.php") (Join-Path $plugins "Border-PM5.phar")

# --- Development tools ---------------------------------------------------------------------------------

if ($Dev) {
	$composer = Join-Path $ServerDir "composer.phar"
	if ((-not (Test-Path $composer)) -or $Update) {
		Step "Installing Composer"
		$installer = Join-Path $Tmp "composer-setup.php"
		$signature = Join-Path $Tmp "composer-setup.sig"
		Download $ComposerInstallerUrl $installer
		Download $ComposerSignatureUrl $signature
		$expected = (Get-Content -Raw -Path $signature).Trim()
		$actual = (Get-FileHash -Algorithm SHA384 -Path $installer).Hash
		if ($expected -ne $actual) { Fail "the Composer installer is corrupt (its checksum doesn't match)" }
		Run "Installing Composer" $Php $installer "--quiet" "--install-dir=$ServerDir" "--filename=composer.phar"
	}

	$tools = Join-Path $Root "tools"
	Push-Location $tools
	try {
		Step "Installing the development tools (Axolotl-PM, PHPStan, PHPUnit)"
		Run "composer install" $Php $composer "install" "--prefer-dist" "--no-interaction" "--no-progress" "--ignore-platform-reqs"
		Step "Running PHPStan"
		Run "PHPStan" $Php "vendor\bin\phpstan" "analyze" "--no-progress" "--memory-limit=2G"
		Step "Running PHPUnit"
		Run "PHPUnit" $Php "vendor\bin\phpunit"
	} finally {
		Pop-Location
	}
}

Remove-Item -Recurse -Force $Tmp

# --- 4. Run --------------------------------------------------------------------------------------------

if ($NoStart) {
	Step "Done. Start the server with: setup.cmd"
	exit 0
}

Step "Starting the server"
Note "Join with Minecraft: Bedrock Edition at localhost, port 19132 (or this computer's IP address)."
Note "Type commands here, without a slash:"
Note "  op <your name>   let yourself use /border in-game"
Note "  border help      the border commands"
Note "  stop             stop the server"
Note "The server's files are in $ServerDir"
Write-Host ""
Set-Location $ServerDir
#quoted, because Windows PowerShell splits arguments like -a.b=c
& $Php "PocketMine-MP.phar" "--no-wizard" "--anonymous-statistics.enabled=0"
exit $LASTEXITCODE
