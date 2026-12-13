# 재기동 (윈도우): 서비스면 서비스를, 아니면 지금 떠 있는 프로세스를 끝내고 같은 명령으로 다시 띄운다.
if ($SERVICE -ne '') {
	Restart-Service -Name $SERVICE -Force
	(Get-Service -Name $SERVICE).WaitForStatus('Running', [TimeSpan]::FromSeconds(30))
} elseif ($AGENT_PID -ne '' -and $AGENT_CMD -ne '') {
	Stop-Process -Id $AGENT_PID -Force
	Start-Sleep -Seconds 2
	# 예약 작업이 끝날 때 같이 꺼지지 않게 WMI 로 띄운다.
	$r = ([wmiclass]'Win32_Process').Create($AGENT_CMD, (Split-Path $BIN))
	if ($r.ReturnValue -ne 0) { throw ('start ' + $r.ReturnValue) }
} else {
	throw 'no service and no process to restart'
}
