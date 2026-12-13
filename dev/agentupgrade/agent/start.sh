#!/bin/bash
# 시험용 에이전트 기동: 에이전트가 죽으면 다시 띄운다 (서비스 재시작을 흉내).
mkdir -p /zabbix/script /etc/zabbix
printf '#!/bin/sh\necho "%s"\n' "$OSV" > /zabbix/script/OS_VERSION_LINUX.sh
chmod 755 /zabbix/script/OS_VERSION_LINUX.sh
C=/etc/zabbix/zabbix_agentd.conf
printf 'LogType=console\nServer=0.0.0.0/0\nHostname=%s\nTimeout=10\n' "$AGENT_NAME" > $C
[ "$REMOTE" = 1 ] && echo 'AllowKey=system.run[*]' >> $C
[ "$NONROOT" = 1 ] || echo 'AllowRoot=1' >> $C
trap 'exit 0' TERM
if [ "$SUDO" = 1 ]; then printf '#!/bin/sh\nexit 0\n' > /usr/bin/sudo; chmod 755 /usr/bin/sudo; fi
if [ "$OWNER" = 1 ]; then
	# 압축을 풀어 zabbix 계정으로 설치하고, 띄워 주는 프로그램 없이 데몬으로 떠 있는 서버
	mkdir -p /zabbix/sbin /zabbix/etc && cp /usr/sbin/zabbix_agentd /zabbix/sbin/
	sed 's/^LogType=.*/LogFile=\/zabbix\/agentd.log\nPidFile=\/zabbix\/agentd.pid/' $C > /zabbix/etc/zabbix_agentd.conf
	chown -R zabbix /zabbix/sbin /zabbix/etc; chown zabbix /zabbix
	su -s /bin/sh zabbix -c "/zabbix/sbin/zabbix_agentd -c /zabbix/etc/zabbix_agentd.conf"
	while true; do sleep 60 & wait $!; done
fi
while true; do /usr/sbin/zabbix_agentd -f -c $C & wait $!; sleep 1; done
