[CmdletBinding()]
param(
    [switch]$Preview
)

$ErrorActionPreference = 'Stop'
$repositoryRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$canonicalRoot = Join-Path $repositoryRoot '.agents\skills'
$claudeRoot = Join-Path $repositoryRoot '.claude\skills'
$manifestPath = Join-Path $claudeRoot '.olekard-product-skills.json'
$skillNames = @(
    'development-orchestrator', 'product-architect', 'business-analyst', 'technical-lead', 'backend-engineer',
    'web-engineer', 'mobile-engineer', 'ui-ux-designer', 'design-system-reviewer',
    'database-architect', 'security-auditor', 'qa-engineer', 'performance-engineer',
    'devops-engineer', 'code-reviewer', 'release-manager', 'documentation-specialist'
)

function Get-TreeHashes([string]$Path) {
    $hashes = @()
    if (Test-Path -LiteralPath $Path -PathType Container) {
        foreach ($file in (Get-ChildItem -LiteralPath $Path -Force -File -Recurse | Sort-Object FullName)) {
            $relativePath = $file.FullName.Substring($Path.Length).TrimStart('\', '/') -replace '\\', '/'
            $hashes += [pscustomobject]@{
                path = $relativePath
                sha256 = (Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash.ToLowerInvariant()
            }
        }
    }
    return ,@($hashes)
}

if (-not (Test-Path -LiteralPath $canonicalRoot -PathType Container)) {
    throw "Canonical skills directory not found: $canonicalRoot"
}
if (-not (Test-Path -LiteralPath $claudeRoot -PathType Container)) {
    throw "Claude skills directory not found: $claudeRoot"
}

$manifest = [pscustomobject]@{ schema_version = 1; skills = @() }
if (Test-Path -LiteralPath $manifestPath -PathType Leaf) {
    try {
        $manifest = Get-Content -LiteralPath $manifestPath -Raw | ConvertFrom-Json
    } catch {
        throw "Cannot read product-skill sync manifest '$manifestPath': $($_.Exception.Message)"
    }
    if ($manifest.schema_version -ne 1) {
        throw "Unsupported product-skill sync manifest schema version: $($manifest.schema_version)"
    }
}

$plans = @()
$nextEntries = @()
$conflicts = @()
foreach ($skillName in $skillNames) {
    $source = Join-Path $canonicalRoot $skillName
    $destination = Join-Path $claudeRoot $skillName
    if (-not (Test-Path -LiteralPath (Join-Path $source 'SKILL.md') -PathType Leaf)) {
        $conflicts += "Canonical skill is missing SKILL.md: $source"
        continue
    }

    $sourceHashes = Get-TreeHashes $source
    $destinationHashes = Get-TreeHashes $destination
    $previousEntry = @($manifest.skills | Where-Object { $_.name -eq $skillName } | Select-Object -First 1)
    $action = 'Create'

    if ($destinationHashes.Count -gt 0) {
        $sourceJson = ConvertTo-Json -InputObject $sourceHashes -Depth 5 -Compress
        $destinationJson = ConvertTo-Json -InputObject $destinationHashes -Depth 5 -Compress
        if ($sourceJson -ceq $destinationJson) {
            $action = 'Already synchronized'
        } elseif ($previousEntry.Count -eq 0) {
            $conflicts += "Destination exists without sync ownership and differs from canonical: $destination"
            continue
        } else {
            $previousJson = ConvertTo-Json -InputObject @($previousEntry[0].files) -Depth 5 -Compress
            if ($destinationJson -cne $previousJson) {
                $conflicts += "Destination was modified independently since the last sync: $destination"
                continue
            }
            $action = 'Update synchronized files'
        }
    } elseif ($previousEntry.Count -gt 0) {
        $conflicts += "Previously synchronized destination was removed; refusing to recreate silently: $destination"
        continue
    }

    $plans += [pscustomobject]@{ name = $skillName; action = $action; source = $source; destination = $destination; files = $sourceHashes }
    $nextEntries += [pscustomobject]@{ name = $skillName; files = $sourceHashes }
}

if ($conflicts.Count -gt 0) {
    throw ("Skill synchronization stopped before writing:`n - " + ($conflicts -join "`n - "))
}

foreach ($plan in $plans) {
    Write-Output ("{0}: {1}" -f $plan.action, $plan.name)
}
if ($Preview) {
    Write-Output 'Preview complete; no files were changed.'
    exit 0
}

foreach ($plan in $plans) {
    foreach ($fileRecord in $plan.files) {
        $sourceFile = Join-Path $plan.source ($fileRecord.path -replace '/', '\')
        $destinationFile = Join-Path $plan.destination ($fileRecord.path -replace '/', '\')
        $destinationDirectory = Split-Path -Parent $destinationFile
        if (-not (Test-Path -LiteralPath $destinationDirectory -PathType Container)) {
            New-Item -ItemType Directory -Path $destinationDirectory -Force | Out-Null
        }
        Copy-Item -LiteralPath $sourceFile -Destination $destinationFile -Force
        $copiedHash = (Get-FileHash -LiteralPath $destinationFile -Algorithm SHA256).Hash.ToLowerInvariant()
        if ($copiedHash -ne $fileRecord.sha256) {
            throw "Hash mismatch after synchronizing '$destinationFile'"
        }
    }
}

$newManifest = [pscustomobject]@{ schema_version = 1; skills = @($nextEntries) }
$temporaryManifest = "$manifestPath.tmp"
ConvertTo-Json -InputObject $newManifest -Depth 8 | Set-Content -LiteralPath $temporaryManifest -Encoding UTF8
Move-Item -LiteralPath $temporaryManifest -Destination $manifestPath -Force

foreach ($skillName in $skillNames) {
    $sourceJson = ConvertTo-Json -InputObject (Get-TreeHashes (Join-Path $canonicalRoot $skillName)) -Depth 5 -Compress
    $destinationJson = ConvertTo-Json -InputObject (Get-TreeHashes (Join-Path $claudeRoot $skillName)) -Depth 5 -Compress
    if ($sourceJson -cne $destinationJson) {
        throw "Synchronization verification failed for '$skillName'"
    }
}
Write-Output ("Verified canonical and Claude copies for {0} product skills." -f $skillNames.Count)
