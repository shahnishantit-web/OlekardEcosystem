[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$repositoryRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$canonicalRoot = Join-Path $repositoryRoot '.agents\skills'
$claudeRoot = Join-Path $repositoryRoot '.claude\skills'
$skillNames = @(
    'development-orchestrator', 'product-architect', 'business-analyst', 'technical-lead', 'backend-engineer',
    'web-engineer', 'mobile-engineer', 'ui-ux-designer', 'design-system-reviewer',
    'database-architect', 'security-auditor', 'qa-engineer', 'performance-engineer',
    'devops-engineer', 'code-reviewer', 'release-manager', 'documentation-specialist'
)
$requiredHeadings = @(
    'Objective', 'Project Context References', 'Responsibilities', 'Execution Workflow',
    'Product-Specific Instructions', 'Mandatory Standards', 'Restrictions',
    'Expected Deliverables', 'Completion Criteria', 'Related Capabilities'
)
$errors = @()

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

foreach ($skillName in $skillNames) {
    $sourceDirectory = Join-Path $canonicalRoot $skillName
    $sourcePath = Join-Path $sourceDirectory 'SKILL.md'
    $claudeDirectory = Join-Path $claudeRoot $skillName
    $claudePath = Join-Path $claudeDirectory 'SKILL.md'

    if (-not (Test-Path -LiteralPath $sourcePath -PathType Leaf)) {
        $errors += "Missing canonical skill: $sourcePath"
        continue
    }
    if (-not (Test-Path -LiteralPath $claudePath -PathType Leaf)) {
        $errors += "Missing Claude skill copy: $claudePath"
        continue
    }

    $content = Get-Content -LiteralPath $sourcePath -Raw
    $frontmatterMatch = [regex]::Match($content, '(?s)\A---\r?\n(?<front>.*?)\r?\n---\r?\n')
    if (-not $frontmatterMatch.Success) {
        $errors += "Invalid or missing YAML frontmatter: $sourcePath"
        continue
    }
    $frontmatter = $frontmatterMatch.Groups['front'].Value
    $nameMatch = [regex]::Match($frontmatter, '(?m)^name:\s*([a-z0-9-]+)\s*$')
    $descriptionMatch = [regex]::Match($frontmatter, '(?m)^description:\s*(\S.*)$')
    if (-not $nameMatch.Success -or $nameMatch.Groups[1].Value -ne $skillName) {
        $errors += "Skill name must match directory '$skillName': $sourcePath"
    }
    if (-not $descriptionMatch.Success -or $descriptionMatch.Groups[1].Value.Length -lt 20) {
        $errors += "Skill needs a useful activation description: $sourcePath"
    }

    foreach ($heading in $requiredHeadings) {
        if ($content -notmatch ('(?m)^##\s+' + [regex]::Escape($heading) + '\s*$')) {
            $errors += "Missing required heading '$heading': $sourcePath"
        }
    }
    if ($content -match '(?i)\b(TODO|FIXME|PLACEHOLDER)\b|\[TBD\]|\{\{[^}]+\}\}') {
        $errors += "Unresolved placeholder found: $sourcePath"
    }

    $referencesMatch = [regex]::Match($content, '(?ms)^## Project Context References\s*\r?\n(?<body>.*?)(?=^##\s|\z)')
    if (-not $referencesMatch.Success) {
        $errors += "Could not read project references: $sourcePath"
    } else {
        $referenceMatches = [regex]::Matches($referencesMatch.Groups['body'].Value, '`([^`]+)`')
        if ($referenceMatches.Count -eq 0) {
            $errors += "No project file references found: $sourcePath"
        }
        foreach ($referenceMatch in $referenceMatches) {
            $relativePath = $referenceMatch.Groups[1].Value -replace '/', '\'
            if (-not (Test-Path -LiteralPath (Join-Path $repositoryRoot $relativePath))) {
                $errors += "Referenced project path does not exist ('$relativePath') in $sourcePath"
            }
        }
    }

    $sourceTree = ConvertTo-Json -InputObject (Get-TreeHashes $sourceDirectory) -Depth 5 -Compress
    $claudeTree = ConvertTo-Json -InputObject (Get-TreeHashes $claudeDirectory) -Depth 5 -Compress
    if ($sourceTree -cne $claudeTree) {
        $errors += "Codex and Claude skill files differ for '$skillName'"
    }
    Write-Output "Validated $skillName"
}

if ($errors.Count -gt 0) {
    Write-Error -Message ("Skill validation failed:`n - " + ($errors -join "`n - "))
    exit 1
}
Write-Output ("PASS: all {0} canonical skills and Claude copies are valid and synchronized." -f $skillNames.Count)
