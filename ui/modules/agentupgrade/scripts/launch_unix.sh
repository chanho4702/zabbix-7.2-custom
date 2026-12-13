# 시작 (리눅스, AIX): 패치 스크립트를 작업 폴더에 만들고, 에이전트가 꺼져도 같이 죽지 않게 분리해서 띄운다.
mkdir -p '{{DIR}}' && chmod 700 '{{DIR}}' && cd '{{DIR}}' || { echo AU_NODIR=1; exit 1; }

# 앞선 패치가 아직 돌고 있으면 파일을 덮어쓰지 않고 그만둔다. (한 서버가 호스트 두 개로 등록된 경우, 느린 내려받기 뒤의 재시도)
if ! mkdir run 2>/dev/null; then
	P=`cat run/pid 2>/dev/null`
	if [ -z "$P" ] || { kill -0 "$P" 2>/dev/null && ps -p "$P" -o args= 2>/dev/null | grep upgrade.sh >/dev/null; }; then
		echo AU_BUSY=1
		exit 0
	fi
	rm -rf run; mkdir run || { echo AU_BUSY=1; exit 0; }
fi
echo $$ > run/pid

rm -f restart.sh log
cat > upgrade.sh <<'AU_EOF_UPGRADE'
{{UPGRADE}}
AU_EOF_UPGRADE
cat > install.sh <<'AU_EOF_INSTALL'
{{INSTALL}}
AU_EOF_INSTALL
{{RESTART}}
echo '{{ID}} QUEUED' > status

# 에이전트 서비스가 멈출 때 같이 죽지 않게 systemd scope 로 옮긴다.
# (--scope 가 없으면 임시 서비스가 되어, 스크립트가 끝날 때 거기서 띄운 새 에이전트까지 systemd 가 종료한다)
R=
if [ "`id -u`" = 0 ] && command -v systemd-run >/dev/null 2>&1 && systemd-run --scope --unit=zbx-agent-upgrade-{{ID}}-test true >/dev/null 2>&1; then
	R='systemd-run --scope --unit=zbx-agent-upgrade-{{ID}}'
fi
S=
command -v setsid >/dev/null 2>&1 && S=setsid
$S nohup $R /bin/sh ./upgrade.sh >/dev/null 2>&1 </dev/null &

# 패치 스크립트가 run/pid 를 넘겨받을 때까지 잠깐 기다린다.
for i in 1 2; do
	[ "`cat run/pid 2>/dev/null`" = $$ ] || break
	sleep 1
done
echo AU_STARTED={{ID}}
