# 패치 (윈도우): 내려받기 → 설치 → 재기동. SYSTEM 예약 작업으로 에이전트와 분리되어 돈다.
$ErrorActionPreference = 'Stop'
$DIR = '{{DIR}}'; $FILE = '{{FILE}}'; $BIN = '{{BIN}}'; $SERVICE = '{{UNIT}}'; $VERSION = '{{VERSION}}'
Set-Location $DIR
$lock = [IO.File]::Open($DIR + '\run.lock', 'OpenOrCreate', 'ReadWrite', 'None')
function St($s) { Set-Content status ('{{ID}} ' + $s) }
$step = 'DOWNLOAD'
try {
cmd /c 'schtasks /Delete /TN ZbxAgentUpgrade /F >nul 2>&1'
St 'DOWNLOADING'
New-Item -ItemType Directory -Force '{{DEST}}' | Out-Null
try { [Net.ServicePointManager]::SecurityProtocol = 3072 } catch {}
$w = New-Object Net.WebClient
$w.Proxy = $null
$w.DownloadFile('{{URL}}', $FILE)
$n = (Get-Item $FILE).Length
if ($n -eq 0 -or ('{{SIZE}}' -ne '' -and $n -ne '{{SIZE}}')) { throw ('size ' + $n) }
$step = 'INSTALL'
St 'INSTALLING'
$global:LASTEXITCODE = 0
{{INSTALL}}
if ($LASTEXITCODE -ne 0) { throw ('exit ' + $LASTEXITCODE) }
$step = 'RESTART'
St 'RESTARTING'
{{RESTART}}
St 'DONE'
} catch { Set-Content log ([string]$_); St ('FAIL ' + $step) }
