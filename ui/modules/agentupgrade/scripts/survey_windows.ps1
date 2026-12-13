# 조사 (윈도우). 아무것도 바꾸지 않는다. 한 줄씩 이어 붙여 실행하므로 큰따옴표와 퍼센트 기호를 쓰지 않는다.
$i = [Security.Principal.WindowsIdentity]::GetCurrent()
'AU_USER=' + $i.Name
'AU_ROOT=' + [int](New-Object Security.Principal.WindowsPrincipal($i)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
$s = Get-WmiObject Win32_Service | Where-Object { $_.PathName -like '*zabbix_agentd.exe*' } | Select-Object -First 1
if ($s) { 'AU_UNIT=' + $s.Name; $b = [regex]::Match($s.PathName, '[A-Za-z]:[^:]*?zabbix_agentd\.exe').Value; 'AU_BIN=' + $b }
$p = Get-ItemProperty HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*, HKLM:\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\* -ErrorAction SilentlyContinue | Where-Object { $_.DisplayName -like 'Zabbix Agent*' } | Select-Object -First 1
if ($p) { 'AU_PKG=' + $p.DisplayName }
'AU_ARCH=' + $env:PROCESSOR_ARCHITECTURE
'AU_DL=powershell'
'AU_END=1'
