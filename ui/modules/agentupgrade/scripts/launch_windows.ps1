# 시작 (윈도우): 패치 스크립트를 작업 폴더에 만들고 예약 작업으로 바로 실행한다. 작업은 시작하자마자 스스로 지운다.
# 명령 길이 제한(8191자) 때문에 스크립트는 gzip + base64 로 보낸다.
$ErrorActionPreference = 'Stop'
New-Item -ItemType Directory -Force '{{DIR}}' | Out-Null
Set-Location '{{DIR}}'
try { $l = [IO.File]::Open('{{DIR}}\run.lock', 'OpenOrCreate', 'ReadWrite', 'None'); $l.Close() } catch { 'AU_BUSY=1'; exit 0 }
function Put($f, $b) { $m = New-Object IO.MemoryStream(,[Convert]::FromBase64String($b)); $g = New-Object IO.Compression.GZipStream($m, [IO.Compression.CompressionMode]::Decompress); $t = (New-Object IO.StreamReader($g, [Text.Encoding]::UTF8)).ReadToEnd(); [IO.File]::WriteAllText('{{DIR}}\' + $f, $t, (New-Object Text.UTF8Encoding($true))) }
Put 'upgrade.ps1' '{{UPGRADE}}'
Put 'install.ps1' '{{INSTALL}}'
Set-Content log ''
Set-Content status '{{ID}} QUEUED'
schtasks /Create /F /RU SYSTEM /RL HIGHEST /SC ONCE /ST 23:59 /TN ZbxAgentUpgrade /TR 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File {{DIR}}\upgrade.ps1' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'schtasks create' }
schtasks /Run /TN ZbxAgentUpgrade | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'schtasks run' }
'AU_STARTED={{ID}}'
