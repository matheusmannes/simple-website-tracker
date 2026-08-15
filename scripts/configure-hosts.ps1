#Requires -RunAsAdministrator

$hostsFile = 'C:\Windows\System32\drivers\etc\hosts'
$requiredHosts = @('client.local', 'analytics.local')
$currentContent = Get-Content -LiteralPath $hostsFile -Raw

foreach ($hostName in $requiredHosts) {
    $escapedHost = [regex]::Escape($hostName)
    $hasEntry = $currentContent -match "(?m)^\s*127\.0\.0\.1\s+.*\b$escapedHost\b"

    if (-not $hasEntry) {
        Add-Content -LiteralPath $hostsFile -Value "127.0.0.1`t$hostName"
        Write-Host "Added $hostName"
    } else {
        Write-Host "$hostName is already configured"
    }
}

Clear-DnsClientCache
Write-Host 'Windows host names are configured.'
