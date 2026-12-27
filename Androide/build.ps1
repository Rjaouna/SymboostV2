param(
    [string]$GradlePath
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($GradlePath)) {
    $wrapperPath = Join-Path $PSScriptRoot 'gradlew.bat'
    if (Test-Path -LiteralPath $wrapperPath) {
        $GradlePath = $wrapperPath
    } else {
        $gradleCommand = Get-Command gradle.bat, gradle -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($gradleCommand) {
            $GradlePath = $gradleCommand.Source
        }
    }
}

if ([string]::IsNullOrWhiteSpace($GradlePath) -or (($GradlePath -match '[\\/]') -and -not (Test-Path -LiteralPath $GradlePath))) {
    throw 'Gradle est introuvable. Vérifie gradlew.bat ou relance ce script avec -GradlePath vers gradle.bat.'
}

if ([string]::IsNullOrWhiteSpace($env:JAVA_HOME)) {
    $studioJdk = 'C:\Program Files\Android\Android Studio\jbr'
    if (Test-Path -LiteralPath (Join-Path $studioJdk 'bin\java.exe')) {
        $env:JAVA_HOME = $studioJdk
    }
}

$sdkCandidates = @(
    $env:ANDROID_SDK_ROOT,
    $env:ANDROID_HOME
)
if (-not [string]::IsNullOrWhiteSpace($env:LOCALAPPDATA)) {
    $sdkCandidates += Join-Path $env:LOCALAPPDATA 'Android\Sdk'
}
if (-not [string]::IsNullOrWhiteSpace($env:USERPROFILE)) {
    $sdkCandidates += Join-Path $env:USERPROFILE 'AppData\Local\Android\Sdk'
}
$sdkCandidates += Join-Path $PSScriptRoot '.android-sdk'
$androidSdk = $sdkCandidates |
    Where-Object { -not [string]::IsNullOrWhiteSpace($_) -and (Test-Path -LiteralPath (Join-Path $_ 'platforms')) } |
    Select-Object -First 1
if ([string]::IsNullOrWhiteSpace($androidSdk)) {
    throw 'Le SDK Android est introuvable. Dans Android Studio, installe Android SDK Platform 37 et Android SDK Build-Tools 36.0.0, puis relance ce script.'
}
$env:ANDROID_HOME = $androidSdk
$env:ANDROID_SDK_ROOT = $androidSdk

& $GradlePath --no-daemon -p $PSScriptRoot :app:assembleDebug
if ($LASTEXITCODE -ne 0) {
    throw "La compilation Android a échoué (code $LASTEXITCODE)."
}

$builtApkPath = Join-Path $PSScriptRoot 'app\build\outputs\apk\debug\app-debug.apk'
$apkPath = Join-Path $PSScriptRoot 'AppSymboost.apk'
if (-not (Test-Path -LiteralPath $builtApkPath)) {
    throw "La compilation est terminée mais l'APK source est introuvable : $builtApkPath"
}
Copy-Item -LiteralPath $builtApkPath -Destination $apkPath -Force

$metadataPath = Join-Path (Split-Path $builtApkPath) 'output-metadata.json'
$metadata = Get-Content -LiteralPath $metadataPath -Raw | ConvertFrom-Json
$version = $metadata.elements[0].versionName
$apkSigner = Join-Path $androidSdk 'build-tools\36.0.0\apksigner.bat'
if (-not (Test-Path -LiteralPath $apkSigner)) { throw 'apksigner est introuvable. Publication annulée.' }
& (Join-Path $PSScriptRoot 'publish.ps1') -ApkPath $apkPath -Version $version -ApkSigner $apkSigner

Write-Host "APK prêt à installer : $apkPath"
