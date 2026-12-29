#Requires -Version 7.2
[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidatePattern('^[a-zA-Z_][a-zA-Z0-9_-]*$')][string] $Database,
    [Parameter(Mandatory)][ValidatePattern('^[a-zA-Z_][a-zA-Z0-9_-]*$')][string] $Username,
    [Parameter(Mandatory)][ValidateRange(1,65535)][int] $Port,
    [Parameter(Mandatory)][string] $Destination,
    [Parameter(Mandatory)][string] $PostgresBin,
    [switch] $ScheduleDaily
)

$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$folder = (Get-Item -LiteralPath $Destination).FullName
$bin = (Get-Item -LiteralPath $PostgresBin).FullName
if (!(Test-Path -LiteralPath $folder -PathType Container) -or
    $folder -eq $root -or $folder.StartsWith("$root\", [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Choose a restricted backup folder outside the installation.'
}
# Use the Windows account's PostgreSQL password file. Never save credentials in task arguments.
$archive = Join-Path $folder "$Database-$(Get-Date -Format yyyyMMdd-HHmmss-fff).dump"
& (Join-Path $bin pg_dump.exe) -w -h 127.0.0.1 -p $Port -U $Username -d $Database -Fc -f "$archive.partial"
if ($LASTEXITCODE) { throw 'Database backup failed. Check PostgreSQL access and disk space.' }
& (Join-Path $bin pg_restore.exe) --list "$archive.partial" | Out-Null
if ($LASTEXITCODE) { throw 'The backup archive could not be read.' }
Rename-Item -LiteralPath "$archive.partial" -NewName ([IO.Path]::GetFileName($archive))
Write-Output $archive

if ($ScheduleDaily) {
    $arguments = '-NoProfile -WindowStyle Hidden -File "{0}" -Database {1} -Username {2} -Port {3} -Destination "{4}" -PostgresBin "{5}"' -f $PSCommandPath,$Database,$Username,$Port,$folder,$bin
    $action = New-ScheduledTaskAction -Execute (Join-Path $PSHOME pwsh.exe) -Argument $arguments
    $trigger = New-ScheduledTaskTrigger -Daily -At '12:00'
    $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
    $account = [Security.Principal.WindowsIdentity]::GetCurrent().Name
    $principal = New-ScheduledTaskPrincipal -UserId $account -LogonType Interactive -RunLevel Limited
    Register-ScheduledTask -TaskName "PUP-PRISM-Backup-$Port-$Database" -Action $action -Trigger $trigger -Settings $settings -Principal $principal
}
