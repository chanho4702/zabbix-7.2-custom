# 패치 (윈도우): 내려받기 → 설치 → 재기동. SYSTEM 예약 작업으로 에이전트와 분리되어 돈다. PowerShell 2 에서도 돌아야 한다.
$ErrorActionPreference = 'Stop'
$DIR = '{{DIR}}'; $FILE = '{{FILE}}'; $BIN = '{{BIN}}'; $CONF = '{{CONF}}'; $VERSION = '{{VERSION}}'
$SERVICE = '{{UNIT}}'; $AGENT_PID = '{{PID}}'; $AGENT_CMD = '{{CMD}}'
Set-Location $DIR
$lock = [IO.File]::Open($DIR + '\run.lock', 'OpenOrCreate', 'ReadWrite', 'None')
function St($s) { Set-Content status ('{{ID}} ' + $s) }
$step = 'DOWNLOAD'
try {
	cmd /c 'schtasks /Delete /TN ZbxAgentUpgrade /F >nul 2>&1'

	# ── 내려받기 ──
	St 'DOWNLOADING'
	New-Item -ItemType Directory -Force '{{DEST}}' | Out-Null
	try { [Net.ServicePointManager]::SecurityProtocol = 3072 } catch {}
	$w = New-Object Net.WebClient
	$w.Proxy = $null
	$w.DownloadFile('{{URL}}', $FILE)
	$n = (Get-Item $FILE).Length
	if ($n -eq 0 -or ('{{SIZE}}' -ne '' -and $n -ne '{{SIZE}}')) { throw ('size ' + $n + ', expected {{SIZE}}') }
	if ('{{SHA256}}' -ne '') {
		$s = [IO.File]::OpenRead($FILE)
		try { $h = [BitConverter]::ToString((New-Object Security.Cryptography.SHA256CryptoServiceProvider).ComputeHash($s)).Replace('-', '') } finally { $s.Close() }
		if ($h -ne '{{SHA256}}') { throw 'sha256 mismatch' }
	}

	# ── 설치 ({{INSTALLER}}) ──
	# 따로 실행해서 스크립트가 exit 로 끝나도 결과를 알 수 있게 한다.
	$step = 'INSTALL'
	St 'INSTALLING'
	cmd /c 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File install.ps1 >> log 2>&1'
	if ($LASTEXITCODE -ne 0) { throw ('install script exit ' + $LASTEXITCODE) }

	# ── 재기동 ──
	$step = 'RESTART'
	St 'RESTARTING'
{{RESTART}}
	St 'DONE'
} catch {
	Add-Content log ([string]$_)
	St ('FAIL ' + $step)
}
