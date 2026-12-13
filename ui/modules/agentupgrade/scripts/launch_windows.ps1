# 시작 (윈도우): 패치 스크립트를 작업 폴더에 만들고 예약 작업으로 바로 실행한다. 작업은 시작하자마자 스스로 지운다.
$ErrorActionPreference = 'Stop'
New-Item -ItemType Directory -Force '{{DIR}}' | Out-Null
Set-Location '{{DIR}}'
try { $l = [IO.File]::Open('{{DIR}}\run.lock', 'OpenOrCreate', 'ReadWrite', 'None'); $l.Close() } catch { 'AU_BUSY=1'; exit 0 }
Set-Content upgrade.ps1 @({{UPGRADE}})
Set-Content log ''
Set-Content status '{{ID}} QUEUED'
schtasks /Create /F /RU SYSTEM /RL HIGHEST /SC ONCE /ST 23:59 /TN ZbxAgentUpgrade /TR 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File {{DIR}}\upgrade.ps1' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'schtasks create' }
schtasks /Run /TN ZbxAgentUpgrade | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'schtasks run' }
'AU_STARTED={{ID}}'
