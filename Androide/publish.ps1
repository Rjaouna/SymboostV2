param(
    [Parameter(Mandatory = $true)][string]$ApkPath,
    [Parameter(Mandatory = $true)][string]$Version,
    [Parameter(Mandatory = $true)][string]$ApkSigner,
    [string]$ReleaseDirectory = (Join-Path $PSScriptRoot '..\private\android-releases')
)

$ErrorActionPreference = 'Stop'
if ($Version -notmatch '^\d+\.\d+\.\d+([+-][A-Za-z0-9.-]+)?$') { throw 'Version Android invalide.' }
if (-not (Test-Path -LiteralPath $ApkPath -PathType Leaf)) { throw 'APK introuvable.' }
$verification = & $ApkSigner verify --verbose --print-certs $ApkPath
if ($LASTEXITCODE -ne 0) { throw 'Signature APK invalide. Publication annulée.' }
$certificate = ($verification | Select-String 'Signer #1 certificate SHA-256 digest: ([a-fA-F0-9]{64})' | Select-Object -First 1).Matches.Groups[1].Value.ToLowerInvariant()
if (-not $certificate) { throw 'Certificat de signature introuvable.' }
$manifestPath = Join-Path $ReleaseDirectory 'current.json'
if (Test-Path -LiteralPath $manifestPath) {
    $previous = Get-Content -LiteralPath $manifestPath -Raw | ConvertFrom-Json
    if ($previous.certificateSha256 -and $previous.certificateSha256 -ne $certificate) {
        throw 'Le certificat diffère de la version publiée. Publication annulée.'
    }
}
$hash = (Get-FileHash -LiteralPath $ApkPath -Algorithm SHA256).Hash.ToLowerInvariant()
New-Item -ItemType Directory -Path $ReleaseDirectory -Force | Out-Null
$target = Join-Path $ReleaseDirectory "$hash.apk"
if (-not (Test-Path -LiteralPath $target)) {
    $temporary = Join-Path $ReleaseDirectory ("upload-" + [guid]::NewGuid().ToString() + '.tmp')
    Copy-Item -LiteralPath $ApkPath -Destination $temporary
    if ((Get-FileHash -LiteralPath $temporary -Algorithm SHA256).Hash.ToLowerInvariant() -ne $hash) { throw 'Copie APK incohérente.' }
    [System.IO.File]::Move($temporary, $target)
}
$manifest = @{ sha256 = $hash; version = $Version; certificateSha256 = $certificate; publishedAt = [DateTimeOffset]::UtcNow.ToString('o') } | ConvertTo-Json
$manifestTemp = Join-Path $ReleaseDirectory ("manifest-" + [guid]::NewGuid().ToString() + '.tmp')
[System.IO.File]::WriteAllText($manifestTemp, $manifest, [System.Text.UTF8Encoding]::new($false))
if (Test-Path -LiteralPath $manifestPath) {
    $backup = Join-Path $ReleaseDirectory ("manifest-backup-" + [guid]::NewGuid().ToString() + '.tmp')
    [System.IO.File]::Replace($manifestTemp, $manifestPath, $backup)
    Remove-Item -LiteralPath $backup
} else {
    [System.IO.File]::Move($manifestTemp, $manifestPath)
}
Write-Host "Version Android $Version publiée dans $ReleaseDirectory"
