# 설치: rpm 패키지 (리눅스, AIX). 기존 zabbix_agentd.conf 는 그대로 둔다 (바뀐 기본값은 .rpmnew 로 생김). root 필요.
# 같은 패키지가 이미 깔려 있으면(설치 후 재기동만 실패한 경우) 넘어가고 재기동만 한다.
N=`rpm -qp "$FILE" 2>/dev/null`
if [ -n "$N" ] && rpm -q "$N"; then exit 0; fi
rpm -Uvh "$FILE"
