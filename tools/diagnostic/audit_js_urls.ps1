$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path

$phpFiles = Get-ChildItem -Recurse -File -Filter *.php | Where-Object {
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\'
}
$jsFiles = Get-ChildItem -Recurse -File -Filter *.js | Where-Object {
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\'
}

$patterns = @(
@'
window\.location(?:\.href)?\s*=\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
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
'@
)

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

$issues = @()

foreach ($js in $jsFiles) {
    $jsContent = Get-Content -Raw -LiteralPath $js.FullName
    $jsRel = $js.FullName.Substring($root.Length + 1).Replace('\\', '/')

    # Find PHP pages that include this JS file
    $includers = @()
    foreach ($php in $phpFiles) {
        $phpContent = Get-Content -Raw -LiteralPath $php.FullName
        if ($phpContent -like "*$jsRel*" -or $phpContent -like "*$(Split-Path $jsRel -Leaf)*") {
            $includers += $php
        }
    }

    # Prepare candidate base paths from includer pages
    $bases = @()
    if ($includers.Count -gt 0) {
        foreach ($inc in $includers) {
            if ($inc.FullName -match '\\app\\root-php\\') {
                $bases += $root
            } else {
                $bases += $inc.DirectoryName
            }
        }
    } else {
        $bases += $root
    }
    $bases = $bases | Select-Object -Unique

    foreach ($p in $patterns) {
        $matches = [regex]::Matches($jsContent, $p, 'IgnoreCase')
        foreach ($m in $matches) {
            $raw = $m.Groups[1].Value
            if (-not $raw) { continue }
            if ($raw -match '^(https?:|//|data:|blob:|mailto:|tel:|#|javascript:)') { continue }
            if ($raw -match '<\?php|\$\{|\$[A-Za-z_]') { continue }

            $target = ($raw -split '[?#]')[0]
            if (-not $target.ToLower().EndsWith('.php')) { continue }

            $found = $false
            $checkedResolved = $null

            foreach ($b in $bases) {
                $resolved = Resolve-FromBase -basePath $b -targetPath $target -workspaceRoot $root
                if ($resolved -like "$root*") {
                    if (-not $checkedResolved) {
                        $checkedResolved = $resolved.Substring($root.Length + 1)
                    }
                    if (Test-Path -LiteralPath $resolved) {
                        $found = $true
                        break
                    }
                }
            }

            if (-not $found) {
                $resolvedText = '[outside-workspace]'
                if ($checkedResolved) {
                    $resolvedText = $checkedResolved
                }
                $issues += [pscustomobject]@{
                    File = $js.FullName.Substring($root.Length + 1)
                    Target = $target
                    Resolved = $resolvedText
                }
            }
        }
    }
}

$uniq = $issues | Sort-Object File, Target -Unique
if (-not $uniq -or $uniq.Count -eq 0) {
    Write-Output 'NO_MISSING_JS_URLS'
} else {
    $uniq | Format-Table -AutoSize | Out-String -Width 260 | Write-Output
}
