$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path

$files = Get-ChildItem -Recurse -File | Where-Object {
    $_.Extension -in @('.php', '.js') -and
    $_.FullName -notmatch '\\.git\\|\\.venv\\|\\tools\\|\\assets\\vendor\\'
}

$phpFiles = $files | Where-Object { $_.Extension -ieq '.php' }
$jsFiles = $files | Where-Object { $_.Extension -ieq '.js' }

function Resolve-Target {
    param([string]$target, [string]$basePath)

    if (-not $target) { return $null }
    $clean = ($target -split '[?#]')[0]
    if (-not $clean.ToLower().EndsWith('.php')) { return $null }

    if ($clean.StartsWith('/')) {
        $trim = $clean.TrimStart('/')
        if ($trim -like 'pos%20beras/*') {
            $trim = $trim.Substring('pos%20beras/'.Length)
        }
        return [IO.Path]::GetFullPath((Join-Path $root $trim))
    }
    if ($clean -like 'modules/*' -or $clean -like 'api/*' -or $clean -like 'utils/*' -or $clean -like 'auth/*') {
        return [IO.Path]::GetFullPath((Join-Path $root $clean))
    }
    return [IO.Path]::GetFullPath((Join-Path $basePath $clean))
}

$patterns = @(
@'
BASE_URL\s*\+\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
POS_BASE_URL\s*\+\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
baseUrl\s*\+\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@,
@'
\$base_url\s*\.\s*["']([^"']+\.php(?:\?[^"']*)?)["']
'@
)

$issues = @()

$jsIncluders = @{}
foreach ($js in $jsFiles) {
    $jsRel = $js.FullName.Substring($root.Length + 1).Replace('\\', '/')
    $leaf = Split-Path $jsRel -Leaf
    $jsIncluders[$js.FullName] = @()

    foreach ($php in $phpFiles) {
        $phpContent = Get-Content -Raw -LiteralPath $php.FullName
        if ($phpContent -like "*$jsRel*" -or $phpContent -like "*$leaf*") {
            $jsIncluders[$js.FullName] += $php.FullName
        }
    }
}

foreach ($f in $files) {
    $content = Get-Content -Raw -LiteralPath $f.FullName

    $bases = @()
    if ($f.Extension -ieq '.php') {
        if ($f.FullName -match '\\app\\root-php\\') {
            $bases += $root
        } else {
            $bases += $f.DirectoryName
        }
    } else {
        $includers = $jsIncluders[$f.FullName]
        if ($includers -and $includers.Count -gt 0) {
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
    }
    $bases = $bases | Select-Object -Unique

    foreach ($p in $patterns) {
        $matches = [regex]::Matches($content, $p, 'IgnoreCase')
        foreach ($m in $matches) {
            $raw = $m.Groups[1].Value
            if (-not $raw) { continue }
            if ($raw -match '^(https?:|//|data:|blob:)') { continue }

            if ($raw -match '\$\{|<\?php|\$[A-Za-z_]') {
                $staticPath = ($raw -split '\$\{')[0]
                if ($staticPath -match '\.php') {
                    $raw = $staticPath
                } else {
                    continue
                }
            }

            $found = $false
            $sample = ''
            foreach ($b in $bases) {
                $resolved = Resolve-Target -target $raw -basePath $b
                if (-not $resolved) { continue }
                if ($resolved -notlike "$root*") { continue }

                if (-not $sample) {
                    $sample = $resolved.Substring($root.Length + 1)
                }
                if (Test-Path -LiteralPath $resolved) {
                    $found = $true
                    break
                }
            }

            if (-not $found) {
                if (-not $sample) { $sample = '[outside-workspace]' }
                $issues += [pscustomobject]@{
                    File = $f.FullName.Substring($root.Length + 1)
                    Target = ($raw -split '[?#]')[0]
                    Resolved = $sample
                }
            }
        }
    }
}

$uniq = $issues | Sort-Object File, Target -Unique
if (-not $uniq -or $uniq.Count -eq 0) {
    Write-Output 'NO_MISSING_RUNTIME_BASEURL_URLS'
} else {
    $uniq | Format-Table -AutoSize | Out-String -Width 260 | Write-Output
}
