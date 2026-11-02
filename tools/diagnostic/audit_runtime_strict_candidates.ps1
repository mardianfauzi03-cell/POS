$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path

$files = Get-ChildItem -Recurse -File | Where-Object {
    $_.Extension -in @('.php', '.js') -and
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\|\\assets\\vendor\\'
}

$candidates = @()

$rxHasNetwork = @(
    'fetch\s*\(',
    '\$\.(ajax|get|post)\s*\(',
    '\.open\s*\(',
    'window\.location(\.href)?\s*=',
    'header\s*\(\s*["'']Location:',
    'url\s*:\s*'
)

$rxStaticSimple = @(
    'fetch\s*\(\s*["''][^"'']+\.php(?:\?[^"'']*)?["'']\s*\)',
    'url\s*:\s*["''][^"'']+\.php(?:\?[^"'']*)?["'']',
    'window\.location(\.href)?\s*=\s*["''][^"'']+\.php(?:\?[^"'']*)?["'']',
    'header\s*\(\s*["'']Location:\s*[^"'']+\.php(?:\?[^"'']*)?["'']\s*\)'
)

$rxComplexMarkers = @(
    '\$\{',
    '\$[A-Za-z_]',
    '\+',
    '\.\s*["'']',
    'BASE_URL|POS_BASE_URL|baseUrl|base_url',
    'encodeURIComponent\s*\('
)

function Test-AnyMatch {
    param([string]$Text, [array]$Regexes)
    foreach ($rx in $Regexes) {
        if ($Text -match $rx) { return $true }
    }
    return $false
}

foreach ($f in $files) {
    $rel = $f.FullName.Substring($root.Length + 1)
    $lines = Get-Content -LiteralPath $f.FullName

    for ($i = 0; $i -lt $lines.Count; $i++) {
        $line = $lines[$i]
        $trim = $line.Trim()
        $lineNum = $i + 1

        if ([string]::IsNullOrWhiteSpace($trim)) { continue }
        if ($trim -notmatch '\.php') { continue }
        if (-not (Test-AnyMatch -Text $trim -Regexes $rxHasNetwork)) { continue }
        if (Test-AnyMatch -Text $trim -Regexes $rxStaticSimple) { continue }
        if (-not (Test-AnyMatch -Text $trim -Regexes $rxComplexMarkers)) { continue }

        $kind = 'runtime-url'
        if ($trim -match 'fetch\s*\(') { $kind = 'fetch' }
        elseif ($trim -match '\$\.ajax\s*\(') { $kind = 'ajax' }
        elseif ($trim -match '\$\.(get|post)\s*\(') { $kind = 'jquery' }
        elseif ($trim -match '\.open\s*\(') { $kind = 'xhr' }
        elseif ($trim -match 'window\.location') { $kind = 'location' }
        elseif ($trim -match 'header\s*\(') { $kind = 'php-header' }
        elseif ($trim -match 'url\s*:') { $kind = 'url-prop' }

        $candidates += [pscustomobject]@{
            File = $rel
            Line = $lineNum
            Kind = $kind
            Reason = 'dynamic/concatenated URL requires manual path validation'
            Snippet = $trim
        }
    }
}

$uniq = $candidates | Sort-Object File, Line -Unique
if (-not $uniq -or $uniq.Count -eq 0) {
    Write-Output 'NO_STRICT_RUNTIME_CANDIDATES'
} else {
    $uniq | Select-Object File, Line, Kind, Reason, Snippet | Format-Table -Wrap -AutoSize | Out-String -Width 320 | Write-Output
}
