$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
$files = Get-ChildItem -Recurse -File -Filter *.php | Where-Object {
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\'
}

$issues = @()
$pattern = @"
(?:href|action)\s*=\s*"([^"]+\.php(?:\?[^"#]*)?)"|header\(\s*"Location:\s*([^"]+\.php(?:\?[^"\)]*)?)"
"@

foreach ($f in $files) {
    $content = Get-Content -Raw -LiteralPath $f.FullName
    $matches = [regex]::Matches($content, $pattern, 'IgnoreCase')

    foreach ($m in $matches) {
        $raw = if ($m.Groups[1].Value) { $m.Groups[1].Value } else { $m.Groups[2].Value }
        if (-not $raw) { continue }
        if ($raw -match '^(https?:|#|javascript:|mailto:|tel:)') { continue }
        if ($raw -match '<\?php|\$\{|\$[A-Za-z_]') { continue }

        $target = ($raw -split '[?#]')[0]
        if (-not $target.ToLower().EndsWith('.php')) { continue }

        if ($f.FullName -match '\\app\\root-php\\') {
            $base = $root
        } else {
            $base = $f.DirectoryName
        }

        $resolved = [System.IO.Path]::GetFullPath((Join-Path $base $target))
        if ($resolved -notlike "$root*") { continue }

        if (-not (Test-Path -LiteralPath $resolved)) {
            $issues += [pscustomobject]@{
                File = $f.FullName.Substring($root.Length + 1)
                Target = $target
                Resolved = $resolved.Substring($root.Length + 1)
            }
        }
    }
}

$uniq = $issues | Sort-Object File, Target -Unique
if (-not $uniq -or $uniq.Count -eq 0) {
    Write-Output 'NO_MISSING_LINKS'
} else {
    $uniq | Format-Table -AutoSize | Out-String -Width 240 | Write-Output
}
