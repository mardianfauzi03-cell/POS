$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path

$phpFiles = Get-ChildItem -Recurse -File -Filter *.php | Where-Object {
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\|\\assets\\vendor\\'
}
$jsFiles = Get-ChildItem -Recurse -File -Filter *.js | Where-Object {
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\|\\assets\\vendor\\'
}

function Resolve-FromBase($basePath, $targetPath, $workspaceRoot) {
    if ($targetPath.StartsWith('/')) {
        $trimmed = $targetPath.TrimStart('/')
        if ($trimmed -like 'pos%20beras/*') {
            $trimmed = $trimmed.Substring('pos%20beras/'.Length)
        }
        return [System.IO.Path]::GetFullPath((Join-Path $workspaceRoot $trimmed))
    }
    return [System.IO.Path]::GetFullPath((Join-Path $basePath $targetPath))
}

function Get-TargetsFromText($text) {
    $targets = New-Object System.Collections.Generic.List[string]

    $rxQuotedPhp = @"
["']([^"']+\.php(?:\?[^"']*)?)["']
"@

    foreach ($m in [regex]::Matches($text, 'onclick\s*=\s*"([^"]+)"', 'IgnoreCase')) {
        $code = $m.Groups[1].Value
        foreach ($u in [regex]::Matches($code, $rxQuotedPhp, 'IgnoreCase')) {
            $targets.Add($u.Groups[1].Value)
        }
    }
    foreach ($m in [regex]::Matches($text, "onclick\s*=\s*'([^']+)'", 'IgnoreCase')) {
        $code = $m.Groups[1].Value
        foreach ($u in [regex]::Matches($code, $rxQuotedPhp, 'IgnoreCase')) {
            $targets.Add($u.Groups[1].Value)
        }
    }

    foreach ($m in [regex]::Matches($text, 'data-[a-z0-9_-]+\s*=\s*"([^"]+\.php(?:\?[^"#]*)?)"', 'IgnoreCase')) {
        $targets.Add($m.Groups[1].Value)
    }
    foreach ($m in [regex]::Matches($text, "data-[a-z0-9_-]+\s*=\s*'([^']+\.php(?:\?[^'#]*)?)'", 'IgnoreCase')) {
        $targets.Add($m.Groups[1].Value)
    }

    $patterns = @(
@'
fetch\(\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
\$\.(?:get|post)\(\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
url\s*:\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
\.open\(\s*["'][A-Z]+["']\s*,\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
window\.location(?:\.href)?\s*=\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@
    )

    foreach ($p in $patterns) {
        foreach ($m in [regex]::Matches($text, $p, 'IgnoreCase')) {
            $targets.Add($m.Groups[1].Value)
        }
    }

    return $targets
}

$issues = @()

$jsIncluders = @{}
foreach ($js in $jsFiles) {
    $jsRel = $js.FullName.Substring($root.Length + 1).Replace('\\', '/')
    $leaf = Split-Path $jsRel -Leaf
    $jsIncluders[$js.FullName] = @()

    foreach ($php in $phpFiles) {
        $content = Get-Content -Raw -LiteralPath $php.FullName
        if ($content -like "*$jsRel*" -or $content -like "*$leaf*") {
            $jsIncluders[$js.FullName] += $php.FullName
        }
    }
}

foreach ($php in $phpFiles) {
    $content = Get-Content -Raw -LiteralPath $php.FullName
    $targets = Get-TargetsFromText -text $content
    $base = if ($php.FullName -match '\\app\\root-php\\') { $root } else { $php.DirectoryName }

    foreach ($raw in $targets) {
        if (-not $raw) { continue }
        if ($raw -match '^(https?:|//|data:|blob:|mailto:|tel:|#|javascript:)') { continue }
        if ($raw -match '<\?php|\$\{|\$[A-Za-z_]') { continue }

        $target = ($raw -split '[?#]')[0]
        if (-not $target.ToLower().EndsWith('.php')) { continue }

        $resolved = Resolve-FromBase -basePath $base -targetPath $target -workspaceRoot $root
        if ($resolved -notlike "$root*") { continue }

        if (-not (Test-Path -LiteralPath $resolved)) {
            $issues += [pscustomobject]@{
                Source = $php.FullName.Substring($root.Length + 1)
                Type = 'php-inline'
                Target = $target
                Resolved = $resolved.Substring($root.Length + 1)
            }
        }
    }
}

foreach ($js in $jsFiles) {
    $content = Get-Content -Raw -LiteralPath $js.FullName
    $targets = Get-TargetsFromText -text $content

    $bases = @()
    $includers = $jsIncluders[$js.FullName]
    if ($includers.Count -gt 0) {
        foreach ($inc in $includers) {
            if ($inc -match '\\app\\root-php\\') {
                $bases += $root
            } else {
                $bases += (Split-Path $inc -Parent)
            }
        }
    } else {
        $bases += $root
    }
    $bases = $bases | Select-Object -Unique

    foreach ($raw in $targets) {
        if (-not $raw) { continue }
        if ($raw -match '^(https?:|//|data:|blob:|mailto:|tel:|#|javascript:)') { continue }
        if ($raw -match '<\?php|\$\{|\$[A-Za-z_]') { continue }

        $target = ($raw -split '[?#]')[0]
        if (-not $target.ToLower().EndsWith('.php')) { continue }

        $exists = $false
        $sample = ''
        foreach ($b in $bases) {
            $resolved = Resolve-FromBase -basePath $b -targetPath $target -workspaceRoot $root
            if ($resolved -like "$root*") {
                if (-not $sample) { $sample = $resolved.Substring($root.Length + 1) }
                if (Test-Path -LiteralPath $resolved) {
                    $exists = $true
                    break
                }
            }
        }

        if (-not $exists) {
            if (-not $sample) { $sample = '[outside-workspace]' }
            $issues += [pscustomobject]@{
                Source = $js.FullName.Substring($root.Length + 1)
                Type = 'js-endpoint'
                Target = $target
                Resolved = $sample
            }
        }
    }
}

$uniq = $issues | Sort-Object Source, Target -Unique
if (-not $uniq -or $uniq.Count -eq 0) {
    Write-Output 'NO_MISSING_URLS_FULL_AUDIT'
} else {
    $uniq | Format-Table -AutoSize | Out-String -Width 280 | Write-Output
}
