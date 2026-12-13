# 조사 (리눅스, AIX). 서버의 에이전트가 어떻게 설치되어 있고 패치할 수 있는지 본다. 아무것도 바꾸지 않는다.
# 결과는 AU_이름=값 줄로 출력한다. 에이전트 Timeout(기본 3초) 안에 끝나야 한다.
# 에이전트를 부팅 때 띄우면 PATH 가 짧다. AIX 의 curl, sudo 는 보통 /opt/freeware/bin 에 있다.
PATH=$PATH:/usr/sbin:/sbin:/usr/local/bin:/opt/freeware/bin
U=`id -u`
echo "AU_USER=`id -un 2>/dev/null || echo $U`"
echo "AU_UID=$U"
echo "AU_ARCH=`uname -m`"

# 이 명령을 실행한 에이전트 프로세스(A)와 그 부모인 주 프로세스(M)
args() { if [ -r /proc/$1/cmdline ]; then tr '\000' ' ' < /proc/$1/cmdline; else ps -o args= -p $1 2>/dev/null; fi; }
A=$PPID
if [ -r /proc/$A/status ] && grep '^PPid:' /proc/$A/status >/dev/null 2>&1; then
	M=`sed -n 's/^PPid:[^0-9]*//p' /proc/$A/status`
else
	M=`ps -o ppid= -p $A 2>/dev/null | tr -d ' '`
fi
case "`args $M`" in *zabbix_agentd*) ;; *) M=$A ;; esac
L=`args $M`
echo "AU_PID=$M"

B=`readlink /proc/$M/exe 2>/dev/null | sed 's/ (deleted)$//'`
[ -n "$B" ] || B=`echo "$L" | cut -d' ' -f1 | sed 's/:$//'`
# 경로 없이 실행했으면 PATH 에서 찾는다 (/proc 로 알 수 없는 AIX).
case "$B" in /*) ;; ?*) B=`command -v "$B" 2>/dev/null` ;; esac
echo "AU_BIN=$B"
set -- $L
C=; F=0
while [ $# -gt 0 ]; do
	case "$1" in
		-c|--config) C=$2 ;;
		--config=*) C=`echo "$1" | cut -d= -f2` ;;
		-f|--foreground) F=1 ;;
	esac
	shift
done
echo "AU_CONF=$C"
# AIX: inittab 에 respawn 으로 등록돼 있으면 종료했을 때 init 이 다시 띄운다.
if [ -n "$B" ] && command -v lsitab >/dev/null 2>&1 && lsitab -a 2>/dev/null | grep ':respawn:' | grep -F "$B" >/dev/null; then F=1; fi
echo "AU_FG=$F"

# 설치 폴더에 쓸 수 있으면 root 가 아니어도 파일을 바꿀 수 있다
D=`dirname "$B"`
if [ -w "$D" ]; then echo AU_WRITE=1; else echo AU_WRITE=0; fi

# 패키지로 설치했는지
P=
if command -v rpm >/dev/null 2>&1; then P=`rpm -qf --qf '%{NAME}' "$B" 2>/dev/null` || P=; fi
if [ -z "$P" ] && command -v dpkg >/dev/null 2>&1; then P=`dpkg -S "$B" 2>/dev/null | cut -d: -f1`; fi
if [ -z "$P" ] && command -v lslpp >/dev/null 2>&1; then P=`lslpp -wqc "$B" 2>/dev/null | cut -d: -f2`; fi
echo "AU_PKG=$P"

# 서비스로 떠 있는지
S=`sed -n 's#.*/system\.slice/\(.*\)\.service.*#\1#p' /proc/$M/cgroup 2>/dev/null | head -n 1`
# cron, rc.local, ssh 에서 띄운 에이전트는 그쪽 서비스에 들어 있다. 남의 서비스를 재시작하면 안 되므로 에이전트의 서비스인지 확인한다.
if [ -n "$S" ]; then
	I=`systemctl show -p Id -p MainPID -p ExecStart "$S.service" 2>/dev/null`
	echo "$I" | grep "^MainPID=$M\$" >/dev/null || echo "$I" | grep 'zabbix_agentd\|^Id=zabbix.agent' >/dev/null || S=
fi
echo "AU_UNIT=$S"
[ -z "$S" ] || echo "AU_RESPAWN=`systemctl show -p Restart "$S.service" 2>/dev/null | cut -d= -f2`"
# AIX 의 서비스 관리(SRC)로 떠 있는지. lssrc 줄: 이름 그룹 PID active
command -v lssrc >/dev/null 2>&1 && echo "AU_SRC=`lssrc -a 2>/dev/null | awk -v p="$M" '$NF == "active" && $(NF-1) == p {print $1}' | head -n 1`"
for f in /etc/init.d/zabbix-agent /etc/init.d/zabbix_agentd /etc/init.d/zabbix-agentd \
		/etc/rc.d/init.d/zabbix-agent /etc/rc.d/init.d/zabbix_agentd /etc/rc.d/init.d/zabbix-agentd; do
	# 지금 떠 있는 에이전트와 다른 프로그램을 띄우는 스크립트면 쓰지 않는다.
	[ -x $f ] && { [ -n "$P" ] || grep -F "$B" $f >/dev/null 2>&1; } && { echo "AU_SYSV=$f"; break; }
done

T=none
for c in curl wget perl; do command -v $c >/dev/null 2>&1 && { T=$c; break; }; done
echo "AU_DL=$T"

if [ "$U" != 0 ] && [ "{{CHECK_SUDO}}" = 1 ] && command -v sudo >/dev/null 2>&1 && sudo -n true </dev/null >/dev/null 2>&1; then
	echo AU_SUDO=1
else
	echo AU_SUDO=0
fi
echo AU_END=1
