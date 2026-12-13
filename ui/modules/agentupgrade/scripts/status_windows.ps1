# 진행 확인 (윈도우): 상태와 로그 끝부분을 읽는다.
Set-Location '{{DIR}}'
'AU_STATUS=' + (Get-Content status | Select-Object -First 1)
Get-Content log | Select-Object -Last 40
