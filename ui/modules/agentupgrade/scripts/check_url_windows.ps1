# 조사: 이 서버에서 패치 파일 주소(웹 서버)에 접속되는지.
$c = New-Object Net.Sockets.TcpClient
$ok = 0
try { $ok = [int]$c.BeginConnect('{{HOST}}', {{PORT}}, $null, $null).AsyncWaitHandle.WaitOne(1500); if ($ok -and -not $c.Connected) { $ok = 0 } } catch { $ok = 0 }
'AU_NET=' + $ok
