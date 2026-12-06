#!/bin/bash
# 에이전트 설정 일괄 변경 - 5버전 방식 설치 (모듈 방식이 안 될 때만 쓴다).
#
#   sh install_legacy.sh [프론트엔드 경로] [routing.php 경로]
#   기본값: /usr/share/zabbix  /usr/share/zabbix/autoever/routing.php
#
# 하는 일
#   1) agentconf/ 폴더           → <프론트엔드>/agentconf/          (실제 코드, 모듈과 같은 코드)
#   2) local/app/controllers/*   → <프론트엔드>/local/app/controllers/  (Zabbix 5.0 기본 사용자 폴더)
#      local/app/views/*         → <프론트엔드>/local/app/views/
#   3) routing.php  : return [ 바로 아래에 액션 4줄 추가        (원본은 .YYYYMMDDHHMMSS 로 백업)
#   4) menu.inc.php : 관리 > 스크립트 아래에 메뉴 1줄 추가       (원본은 .YYYYMMDDHHMMSS 로 백업)
#   이미 들어가 있으면 다시 넣지 않는다. php -l 검사에 실패하면 백업으로 되돌린다.
#   다른 코어 파일은 건드리지 않는다.

set -u
ZBX_ROOT="${1:-/usr/share/zabbix}"
ROUTING="${2:-$ZBX_ROOT/autoever/routing.php}"
MENU="$ZBX_ROOT/include/menu.inc.php"
HERE="$(cd "$(dirname "$0")" && pwd)"
D="$(date +%Y%m%d%H%M%S)"

die() { echo "[중단] $*"; exit 1; }
lint() {
	if command -v php >/dev/null 2>&1; then
		php -l "$1" >/dev/null 2>&1
	else
		echo "  (php 명령이 없어 문법 검사는 건너뜀: $1)"; return 0
	fi
}

echo "프론트엔드 : $ZBX_ROOT"
echo "routing.php: $ROUTING"
echo "menu.inc.php: $MENU"

[ -f "$ZBX_ROOT/zabbix.php" ] || die "$ZBX_ROOT 에 zabbix.php 가 없습니다. 프론트엔드 경로를 첫 번째 인자로 주세요."
[ -f "$ROUTING" ] || die "$ROUTING 이 없습니다. 고객 5버전 routing.php 경로를 두 번째 인자로 주세요."
[ -d "$HERE/agentconf" ] || die "$HERE/agentconf 폴더가 없습니다. zip 을 푼 폴더에서 실행하세요."
[ -d "$ZBX_ROOT/modules/agentconf" ] && die "$ZBX_ROOT/modules/agentconf 가 있습니다. 모듈 방식과 함께 쓰면 안 됩니다. 모듈을 끄고 폴더를 지운 뒤 다시 실행하세요."

# 1~2) 파일 복사 (기존 파일이 있으면 백업 후 덮어씀)
copy() {
	src="$1"; dst="$2"
	mkdir -p "$(dirname "$dst")"
	if [ -e "$dst" ]; then
		cmp -s "$src" "$dst" && return 0      # 같은 파일이면 그대로
		cp -p "$dst" "$dst.$D"
	fi
	cp -p "$src" "$dst"
}
echo "[1] agentconf 폴더 복사"
if [ -d "$ZBX_ROOT/agentconf" ]; then
	# 설정 파일과 결과(data)는 그대로 둔다
	cp -p "$ZBX_ROOT/agentconf/conf/agentconf.conf.php" "$ZBX_ROOT/agentconf/conf/agentconf.conf.php.$D" 2>/dev/null
	( cd "$HERE/agentconf" && find . -type f ! -path "./data/*" ! -path "./conf/*" ) | while read -r f; do
		copy "$HERE/agentconf/$f" "$ZBX_ROOT/agentconf/$f"
	done
else
	cp -rp "$HERE/agentconf" "$ZBX_ROOT/agentconf"
fi
chmod -R a+rX "$ZBX_ROOT/agentconf"

echo "[2] local/app/controllers, local/app/views 복사"
( cd "$HERE/local" && find . -type f ) | while read -r f; do
	copy "$HERE/local/$f" "$ZBX_ROOT/local/$f"
done
chmod -R a+rX "$ZBX_ROOT/local"

# 3) routing.php
echo "[3] routing.php"
if grep -q "'agentconf.view'" "$ROUTING"; then
	echo "  이미 들어 있음 - 건너뜀"
else
	grep -qE "^[[:space:]]*return[[:space:]]*\[" "$ROUTING" || die "routing.php 에서 'return [' 줄을 찾지 못했습니다. 문서의 '직접 넣기' 를 따라 손으로 넣으세요."
	cp -p "$ROUTING" "$ROUTING.$D"
	# 배열 맨 앞(return [ 바로 아래)에 넣는다. 맨 끝에 넣으면 앞 줄 쉼표 유무에 따라 문법 오류가 날 수 있다.
	awk '
		!done && /^[ 	]*return[ 	]*\[/ {
			print
			print "    //# 에이전트 설정 일괄 변경 (agentconf)"
			print "    '\''agentconf.view'\''     => ['\''CControllerAgentConfView'\'',     '\''layout.htmlpage'\'', '\''agentconf.view'\''],"
			print "    '\''agentconf.upload'\''   => ['\''CControllerAgentConfUpload'\'',   '\''layout.htmlpage'\'', null],"
			print "    '\''agentconf.exec'\''     => ['\''CControllerAgentConfExec'\'',     '\''layout.json'\'',     '\''agentconf.json'\''],"
			print "    '\''agentconf.download'\'' => ['\''CControllerAgentConfDownload'\'', null,               null],"
			done = 1; next
		}
		{ print }
	' "$ROUTING.$D" > "$ROUTING"
	if grep -q "'agentconf.view'" "$ROUTING" && lint "$ROUTING"; then
		echo "  추가함 (백업: $ROUTING.$D)"
	else
		cp -p "$ROUTING.$D" "$ROUTING"
		die "routing.php 에 넣지 못했거나 문법 오류 → 백업으로 되돌렸습니다. 문서의 '직접 넣기' 를 따라 손으로 넣으세요."
	fi
fi

# 4) menu.inc.php (메뉴는 없어도 주소로 열 수 있으므로 실패해도 중단하지 않는다)
echo "[4] menu.inc.php"
if [ ! -f "$MENU" ]; then
	echo "  $MENU 없음 - 건너뜀 (주소 zabbix.php?action=agentconf.view 로 연다)"
elif grep -q "agentconf.view" "$MENU"; then
	echo "  이미 들어 있음 - 건너뜀"
elif [ "$(grep -c "setAliases(\['script.edit'\])," "$MENU")" != "1" ]; then
	echo "  관리 > 스크립트 메뉴 줄을 찾지 못함 - 건너뜀 (문서의 '직접 넣기' 참고, 주소로는 열림)"
else
	cp -p "$MENU" "$MENU.$D"
	awk '
		{ print }
		!done && /setAliases\(\[\x27script\.edit\x27\]\),/ {
			match($0, /^[ 	]*/); ind = substr($0, 1, RLENGTH)
			print ind "(new CMenuItem(\"에이전트 설정 일괄 변경\"))"
			print ind "\t->setAction(\x27agentconf.view\x27),"
			done = 1
		}
	' "$MENU.$D" > "$MENU"
	if grep -q "agentconf.view" "$MENU" && lint "$MENU"; then
		echo "  추가함 (백업: $MENU.$D)"
	else
		cp -p "$MENU.$D" "$MENU"
		echo "  menu.inc.php 에 넣지 못했거나 문법 오류 → 백업으로 되돌림 (메뉴 없이 주소로 연다)"
	fi
fi

echo
echo "완료. 다음 단계"
echo "  - $ZBX_ROOT/agentconf/conf/agentconf.conf.php 의 data_dir 을 웹 루트 밖 폴더로 (문서 2번)"
echo "  - 브라우저: 관리 > 에이전트 설정 일괄 변경  또는  zabbix.php?action=agentconf.view"
echo "  - 되돌리기: sh uninstall_legacy.sh $ZBX_ROOT $ROUTING"
