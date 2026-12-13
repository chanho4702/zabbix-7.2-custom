# 조사 (윈도우). 아무것도 바꾸지 않는다. 한 줄씩 이어 붙여 실행하므로 큰따옴표와 퍼센트 기호를 쓰지 않는다. PowerShell 2 에서도 돌아야 한다.
$i = [Security.Principal.WindowsIdentity]::GetCurrent()
'AU_USER=' + $i.Name
'AU_ROOT=' + [int](New-Object Security.Principal.WindowsPrincipal($i)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
# 에이전트 서비스가 하나면 그것이다. WMI 조회는 한 번에 1초쯤 걸리기도 해서 꼭 필요할 때만 한다 (에이전트 Timeout 기본 3초).
$all = @(Get-WmiObject Win32_Service | Where-Object { $_.PathName -like '*zabbix_agentd.exe*' })
$s = $null; $a = $null; $l = ''
if ($all.Count -eq 1) { $s = $all[0] }
# 없거나 여러 개면, 이 명령을 실행한 에이전트를 부모를 따라 찾는다.
if (-not $s) { $h = @{}; Get-WmiObject Win32_Process | ForEach-Object { $h[[string]$_.ProcessId] = $_ }; $x = [string]$PID; foreach ($n in 1..6) { $q = $h[$x]; if (-not $q) { break }; if ($q.Name -eq 'zabbix_agentd.exe') { $a = $q; break }; $x = [string]$q.ParentProcessId } }
if ($a) { 'AU_PID=' + $a.ProcessId; $l = [string]$a.CommandLine; 'AU_CMD=' + $l; $s = $all | Where-Object { $_.ProcessId -eq $a.ProcessId } | Select-Object -First 1 }
if ($s) { 'AU_UNIT=' + $s.Name; $l = $s.PathName }
$b = [regex]::Match($l, '[A-Za-z]:[^:]*?zabbix_agentd\.exe').Value
if (-not $b -and $a) { $b = $a.ExecutablePath }
'AU_BIN=' + $b
$d = [string][char]34
$m = [regex]::Match($l, '(?:-c|--config)[ =]+(?:' + $d + '([^' + $d + ']+)' + $d + '|([^ ' + $d + ']+))')
'AU_CONF=' + $m.Groups[1].Value + $m.Groups[2].Value
# msi 로 설치했는지 (Zabbix Agent 2 는 다른 제품이다)
foreach ($r in 'SOFTWARE', 'SOFTWARE\WOW6432Node') { $k = [Microsoft.Win32.Registry]::LocalMachine.OpenSubKey($r + '\Microsoft\Windows\CurrentVersion\Uninstall'); if ($k) { foreach ($n in $k.GetSubKeyNames()) { $v = [string]$k.OpenSubKey($n).GetValue('DisplayName'); if ($v -like 'Zabbix Agent*' -and $v -notlike 'Zabbix Agent 2*') { 'AU_PKG=' + $v } } } }
'AU_ARCH=' + $env:PROCESSOR_ARCHITECTURE
'AU_DL=powershell'
'AU_END=1'
