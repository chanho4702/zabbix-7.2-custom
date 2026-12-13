# 설치: msi 패키지 (윈도우). 3010 은 "성공, 재부팅 필요".
$p = Start-Process msiexec.exe -ArgumentList '/i',$FILE,'/qn','/norestart' -Wait -PassThru
if ($p.ExitCode -ne 0 -and $p.ExitCode -ne 3010) { throw ('msiexec ' + $p.ExitCode) }
