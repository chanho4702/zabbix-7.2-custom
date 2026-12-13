# 설치: bff 패키지 (AIX installp). 기존 설정 파일은 보관했다가, 설치 중에 바뀌었으면 되돌린다. root 필요.
[ -z "$CONF" ] || cp -p "$CONF" conf.before || exit 1
rm -rf bff && mkdir bff && cp "$FILE" bff/ && inutoc bff || exit 1
# -a 설치, -c 확정, -X 공간 늘리기, -Y 라이선스 동의, -g 필요한 것 함께
installp -acXYgd bff all || { echo "installp failed"; exit 1; }
if [ -n "$CONF" ] && ! cmp -s conf.before "$CONF"; then
	[ ! -f "$CONF" ] || cp -p "$CONF" conf.new
	cp -p conf.before "$CONF" || exit 1
	echo "config restored, new one is conf.new"
fi
"$BIN" -V 2>&1 | head -n 1
"$BIN" -V 2>&1 | grep "$VERSION" >/dev/null || { echo "$BIN is not $VERSION"; exit 1; }
