#!/bin/sh
# 패치 (리눅스, AIX): 내려받기 → 설치 → 재기동. 에이전트와 분리되어 대상 서버에서 혼자 돈다.
# 진행 상태는 status 파일, 출력은 log 파일에 남기고 화면이 그 파일을 읽는다.
DIR='{{DIR}}'; FILE='{{FILE}}'; URL='{{URL}}'; VERSION='{{VERSION}}'
BIN='{{BIN}}'; CONF='{{CONF}}'; PID='{{PID}}'; FG='{{FG}}'; UNIT='{{UNIT}}'; SYSV='{{SYSV}}'; SRC='{{SRC}}'
export DIR FILE VERSION BIN CONF
# 에이전트를 다시 띄울 때는 원래 PATH 로 띄운다.
OLDPATH=$PATH
PATH=$PATH:/usr/sbin:/sbin:/usr/local/bin:/opt/freeware/bin
cd "$DIR" || exit 1
echo $$ > run/pid
trap 'rm -rf "$DIR/run"' 0
trap 'exit 1' 1 2 15
umask 022
exec > log 2>&1 < /dev/null
st() { echo "{{ID}} $*" > status; }
fail() { st "FAIL $*"; exit 1; }

# 시작 명령이 먼저 응답하게 잠깐 기다린다. 바로 재기동까지 끝나면 화면이 시작 응답을 못 받는다.
sleep 2

# ── 내려받기 ──
st DOWNLOADING
mkdir -p '{{DEST}}' || fail DOWNLOAD
rm -f "$FILE"
if command -v curl >/dev/null 2>&1; then
	curl -fsS --connect-timeout 10 -m {{TIMEOUT}} -o "$FILE" "$URL" || fail DOWNLOAD
elif command -v wget >/dev/null 2>&1; then
	# wget 에는 전체 제한 시간이 없어서 직접 잰다.
	wget -nv -t 1 -T 30 -O "$FILE" "$URL" &
	W=$!; N=0
	while kill -0 $W 2>/dev/null; do
		N=`expr $N + 1`; [ $N -le {{TIMEOUT}} ] || { echo "download timeout"; kill $W; break; }
		sleep 1
	done
	wait $W || fail DOWNLOAD
elif command -v perl >/dev/null 2>&1; then
	# curl 도 wget 도 없는 서버용. Perl 기본 모듈만 쓴다. http 주소만 된다.
	perl -e 'use IO::Socket::INET; my($u,$f)=@ARGV; alarm {{TIMEOUT}};
		$u=~m{^http://([^/:]+)(?::(\d+))?(/.*)$} or die "http only\n"; my($h,$p,$r)=($1,$2||80,$3);
		my $s=IO::Socket::INET->new(PeerAddr=>$h,PeerPort=>$p,Timeout=>10) or die "connect: $!\n"; binmode $s;
		print $s "GET $r HTTP/1.0\r\nHost: $h:$p\r\n\r\n"; my $l=<$s>; $l=~m{^HTTP/\S+ 200} or die "HTTP: $l";
		while(defined($l=<$s>)){last if $l=~/^\r?\n$/} open(O,">$f") or die "open: $!\n"; binmode O; my $b;
		while(read($s,$b,65536)){print O $b or die "write: $!\n"} close(O) or die "write: $!\n";' "$URL" "$FILE" || fail DOWNLOAD
else
	fail NO_CMD
fi
[ -s "$FILE" ] || fail DOWNLOAD
S=`wc -c < "$FILE" | tr -d ' '`
if [ -n '{{SIZE}}' ] && [ "$S" != '{{SIZE}}' ]; then echo "size $S, expected {{SIZE}}"; fail DOWNLOAD; fi
if [ -n '{{SHA256}}' ]; then
	H=
	if command -v sha256sum >/dev/null 2>&1; then
		H=`sha256sum "$FILE" | cut -d' ' -f1`
	elif command -v openssl >/dev/null 2>&1; then
		H=`openssl dgst -sha256 "$FILE" 2>/dev/null | sed 's/.*= *//'`
	fi
	# 계산할 명령이 없으면(빈 값) 크기만 확인한 것으로 넘어간다.
	[ -z "$H" ] || [ "$H" = '{{SHA256}}' ] || { echo "sha256 mismatch"; fail DOWNLOAD; }
fi

# ── 설치 ({{INSTALLER}}) ──
st INSTALLING
# 첫 줄에 #!/bin/bash 처럼 실행할 셸이 적혀 있으면 그것으로, 없으면 sh 로 실행한다.
I=`sed -n '1s/^#! *//p' install.sh`
${I:-sh} ./install.sh || fail INSTALL

# 스크립트가 재기동까지 하는 것으로 골랐으면 여기서 끝난다.
if [ '{{RESTART_BY}}' = script ]; then st DONE; exit 0; fi

# ── 재기동 ──
st RESTARTING
restart() {
	if [ -f restart.sh ]; then
		sh ./restart.sh
	elif [ -n "$UNIT" ]; then
		# root 가 아니면 systemctl 을 못 쓴다. 강제 종료하면 systemd 가 새 파일로 다시 띄운다 (Restart 설정이 있을 때만 여기에 온다).
		# 이때 이 스크립트도 같이 종료되므로 끝났다고 먼저 적는다.
		# 자식 프로세스를 남기면 systemd 가 90초 동안 기다리므로 한꺼번에 종료한다.
		if [ "`id -u`" = 0 ]; then
			systemctl restart "$UNIT"
		else
			K=`grep -l "^PPid:[^0-9]*$PID\$" /proc/[0-9]*/status 2>/dev/null | cut -d/ -f3`
			st DONE
			kill -9 "$PID" $K
		fi
	elif [ "`id -u`" = 0 ] && [ -n "$SYSV" ]; then
		"$SYSV" restart || { "$SYSV" stop; sleep 3; "$SYSV" start; }
	elif [ "`id -u`" = 0 ] && [ -n "$SRC" ]; then
		# AIX SRC. 멈춘 것을 확인하고 시작한다.
		stopsrc -s "$SRC" || return 1
		N=0
		while lssrc -s "$SRC" | grep "$PID" >/dev/null; do
			N=`expr $N + 1`; [ $N -le 30 ] || { echo "old agent did not stop"; return 1; }
			sleep 1
		done
		startsrc -s "$SRC"
	else
		kill "$PID" || return 1
		N=0
		while kill -0 "$PID" 2>/dev/null; do
			N=`expr $N + 1`; [ $N -le 30 ] || { echo "old agent did not stop"; return 1; }
			sleep 1
		done
		# -f 로 떠 있던 에이전트는 보통 띄워 준 쪽(감시 프로그램)이 다시 띄운다. 잠시 기다린 뒤 직접도 띄워 본다.
		# 이미 떠 있으면 포트가 겹쳐 그냥 끝나므로 결과를 보지 않는다. 떴는지는 화면이 버전으로 확인한다.
		[ "$FG" = 1 ] && sleep 10
		PATH=$OLDPATH
		if [ -n "$CONF" ]; then "$BIN" -c "$CONF"; else "$BIN"; fi || [ "$FG" = 1 ]
	fi
}
restart || fail RESTART
st DONE
