# 설치: zip 압축 파일 (윈도우). 지금 떠 있는 zabbix_agentd.exe 를 새 것으로 바꾼다. 설정 파일은 건드리지 않는다.
# 바꾸기 전에 새 파일이 이 서버에서 실행되는지, 지금 설정 파일을 읽을 수 있는지 먼저 확인한다.
$new = "$DIR\new"
if (Test-Path $new) { Remove-Item $new -Recurse -Force }
New-Item -ItemType Directory $new | Out-Null

# 압축 풀기: PowerShell 5 → .NET 4.5 → 윈도우 탐색기 기능 (2008, 2012) 순서로 되는 것을 쓴다.
if (Get-Command Expand-Archive -ErrorAction SilentlyContinue) {
	Expand-Archive $FILE $new -Force
} else {
	try {
		[void][Reflection.Assembly]::LoadWithPartialName('System.IO.Compression.FileSystem')
		[IO.Compression.ZipFile]::ExtractToDirectory($FILE, $new)
	} catch {
		$shell = New-Object -ComObject Shell.Application
		$shell.NameSpace($new).CopyHere($shell.NameSpace($FILE).Items(), 0x614)
	}
}
$exe = Get-ChildItem $new -Recurse | Where-Object { $_.Name -eq 'zabbix_agentd.exe' } | Select-Object -First 1
if (-not $exe) { 'zabbix_agentd.exe not found in archive'; exit 1 }

$v = [string](& $exe.FullName -V | Select-Object -First 1)
$v
if ($v -notlike "*$VERSION*") { "new agent does not run on this server or is not $VERSION"; exit 1 }
if ($CONF -ne '') {
	& $exe.FullName -c $CONF -t agent.ping
	if ($LASTEXITCODE -ne 0) { "new agent cannot use $CONF"; exit 1 }
}

# 떠 있는 exe 는 덮어쓸 수 없지만 이름은 바꿀 수 있다. 실패하면 되돌린다. 옛 파일은 .old 로 남긴다.
$to = Split-Path $BIN
$tag = '.' + (Get-Date -Format yyyyMMddHHmmss) + '.old'
$done = @()
try {
	foreach ($f in Get-ChildItem $exe.DirectoryName) {
		$path = Join-Path $to $f.Name
		$have = Test-Path $path
		# 에이전트와 dll 은 항상, zabbix_get / zabbix_sender 는 이미 있을 때만 바꾼다.
		if ($f.PSIsContainer -or -not ($f.Name -eq 'zabbix_agentd.exe' -or $f.Extension -eq '.dll' -or ($have -and $f.Extension -eq '.exe'))) { continue }
		if ($have) { Rename-Item $path ($f.Name + $tag) }
		$done += New-Object PSObject -Property @{Path = $path; Old = $(if ($have) { $path + $tag } else { '' })}
		Copy-Item $f.FullName $path
		'replaced ' + $path
	}
} catch {
	[string]$_
	foreach ($d in $done) {
		Remove-Item $d.Path -Force -ErrorAction SilentlyContinue
		if ($d.Old -ne '') { Rename-Item $d.Old (Split-Path $d.Path -Leaf) }
	}
	'restored old files'
	exit 1
}
