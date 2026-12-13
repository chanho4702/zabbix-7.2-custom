# 설치: 압축 파일(tar.gz, tgz, tar.Z, tar). 리눅스와 AIX. 지금 떠 있는 zabbix_agentd 실행 파일만 새 것으로 바꾼다. 설정 파일은 건드리지 않는다.
# 바꾸기 전에 새 파일이 이 서버에서 실행되는지, 지금 설정 파일을 읽을 수 있는지 먼저 확인한다.
# 옛 파일은 작업 폴더의 zabbix_agentd.old 로 남긴다.
rm -rf new && mkdir new && cd new || exit 1
unpack() {
	case "$FILE" in
		*.tar) cat "$FILE" ;;
		*.[Zz]) uncompress -c < "$FILE" ;;
		*) if command -v gunzip >/dev/null 2>&1; then gunzip -c "$FILE"
			elif command -v gzip >/dev/null 2>&1; then gzip -dc "$FILE"
			else perl -MIO::Uncompress::Gunzip=gunzip -e 'binmode STDOUT; gunzip($ARGV[0] => "-") or die "gunzip failed\n"' "$FILE"
			fi ;;
	esac
}
unpack | tar xf - || exit 1
N=`find . -name zabbix_agentd -type f | head -n 1`
[ -n "$N" ] || { echo "zabbix_agentd not found in archive"; exit 1; }
chmod 755 "$N"
"$N" -V > version 2>&1 || { cat version; echo "new agent does not run on this server"; exit 1; }
head -n 1 version
grep "$VERSION" version >/dev/null || { echo "version is not $VERSION"; exit 1; }
if [ -n "$CONF" ]; then
	"$N" -c "$CONF" -t agent.ping || { echo "new agent cannot use $CONF"; exit 1; }
fi
cp -p "$BIN" ../zabbix_agentd.old || exit 1
cp "$N" "$BIN.new" && chmod 755 "$BIN.new" && mv -f "$BIN.new" "$BIN"
