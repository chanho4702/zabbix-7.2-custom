# 설치: msi 패키지 (윈도우). 기존 설정 파일은 보관했다가, 설치 중에 바뀌었으면 되돌린다.
$old = $null
if ($CONF -ne '' -and (Test-Path $CONF)) {
	Copy-Item $CONF "$DIR\conf.before" -Force
	$old = [IO.File]::ReadAllText($CONF)
}
# 1618 은 "다른 설치가 진행 중". 윈도우 업데이트와 겹칠 수 있어 30초씩 10번 기다린다.
for ($i = 0; $i -lt 10; $i++) {
	$p = Start-Process msiexec.exe -ArgumentList '/i', $FILE, '/qn', '/norestart', '/l*v', "$DIR\msi.log" -Wait -PassThru
	if ($p.ExitCode -ne 1618) { break }
	'another installation is running, waiting'
	Start-Sleep -Seconds 30
}
# 3010, 1641 은 "성공, 재부팅 필요"
if (@(0, 3010, 1641) -notcontains $p.ExitCode) {
	$why = @{1602 = 'cancelled'; 1603 = 'fatal error'; 1618 = 'another installation is running'; 1625 = 'blocked by policy'; 1633 = 'wrong CPU type (32/64 bit)'; 1638 = 'another version is already installed'}
	'msiexec ' + $p.ExitCode + ' ' + $why[$p.ExitCode]
	if (Test-Path "$DIR\msi.log") { Get-Content "$DIR\msi.log" | Where-Object { $_ -match 'error \d+|return value 3' } | Select-Object -Last 10 }
	exit 1
}
if ($old -ne $null -and (-not (Test-Path $CONF) -or [IO.File]::ReadAllText($CONF) -ne $old)) {
	if (Test-Path $CONF) { Copy-Item $CONF "$DIR\conf.new" -Force }
	New-Item -ItemType Directory -Force (Split-Path $CONF) | Out-Null
	Copy-Item "$DIR\conf.before" $CONF -Force
	'config restored, new one is conf.new'
}
'msiexec ' + $p.ExitCode
