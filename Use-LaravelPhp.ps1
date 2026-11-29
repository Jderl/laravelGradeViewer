# Selects PHP for the current PowerShell terminal, including Composer and Artisan.
[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [ValidateSet(10, 11, 12, 13)]
    [int] $Laravel,

    [ValidateSet('Auto', 'Xampp', 'Laragon')]
    [string] $Runtime = 'Auto',

    [string] $XamppRoot = 'C:\xampp',

    [string] $LaragonRoot = 'C:\laragon'
)

$supportedPhp = @{
    10 = @('8.3', '8.2', '8.1')
    11 = @('8.4', '8.3', '8.2')
    12 = @('8.5', '8.4', '8.3', '8.2')
    13 = @('8.5', '8.4', '8.3')
}

$phpCandidates = @()
if ($Runtime -ne 'Laragon') {
    $phpCandidates += Get-Item -LiteralPath (Join-Path $XamppRoot 'php\php.exe') -ErrorAction SilentlyContinue
}
if ($Runtime -ne 'Xampp') {
    $phpCandidates += Get-ChildItem -LiteralPath (Join-Path $LaragonRoot 'bin\php') -Directory -ErrorAction SilentlyContinue |
        Sort-Object -Property @{
            Expression = {
                if ($_.Name -match '^php-(\d+\.\d+\.\d+)-') {
                    [version] $Matches[1]
                }
            }
        } -Descending |
        ForEach-Object { Get-Item -LiteralPath (Join-Path $_.FullName 'php.exe') -ErrorAction SilentlyContinue }
}

foreach ($phpCandidate in $phpCandidates) {
    $phpVersion = & $phpCandidate.FullName -n -r 'echo PHP_VERSION;' 2>$null
    if ($LASTEXITCODE -ne 0 -or $phpVersion -notmatch '^(\d+\.\d+)\.\d+$') {
        continue
    }
    if ($Matches[1] -notin $supportedPhp[$Laravel]) {
        continue
    }

    $otherPaths = $env:Path -split ';' | Where-Object { $_ -and $_ -ne $phpCandidate.DirectoryName }
    $env:Path = (@($phpCandidate.DirectoryName) + $otherPaths) -join ';'
    Write-Output "Laravel $Laravel uses PHP $phpVersion in this terminal ($($phpCandidate.FullName))."
    return
}

$requiredVersions = $supportedPhp[$Laravel] -join ', '
throw "No compatible PHP executable found for Laravel $Laravel with runtime '$Runtime'. Supported PHP versions: $requiredVersions."
