# 조사: 이 서버에서 패치 파일 주소(웹 서버)에 접속되는지. 응답이 오기만 하면 된다 (403, 404 도 접속은 된 것).
PATH=$PATH:/usr/sbin:/sbin:/usr/local/bin:/opt/freeware/bin
if command -v curl >/dev/null 2>&1; then
	curl -s -o /dev/null --connect-timeout 2 -m 2 '{{URL}}' && N=1
elif command -v wget >/dev/null 2>&1; then
	wget -q -T 2 -t 1 -S --spider '{{URL}}' 2>&1 | grep 'HTTP/' >/dev/null && N=1
elif command -v perl >/dev/null 2>&1; then
	perl -MIO::Socket::INET -e 'IO::Socket::INET->new(PeerAddr=>$ARGV[0],PeerPort=>$ARGV[1],Timeout=>2) or exit 1' '{{HOST}}' '{{PORT}}' && N=1
fi
echo "AU_NET=${N:-0}"
