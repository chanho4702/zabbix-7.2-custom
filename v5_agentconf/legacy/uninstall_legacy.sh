#!/bin/bash
# 에이전트 설정 일괄 변경 - 5버전 방식 제거.
#
#   sh uninstall_legacy.sh [프론트엔드 경로] [routing.php 경로]
#
# routing.php / menu.inc.php 에서 agentconf 줄만 지우고(원본은 .YYYYMMDDHHMMSS 로 백업),
# local/app 의 agentconf 파일과 <프론트엔드>/agentconf 폴더를 지운다.
# 결과 저장 폴더(data_dir)는 지우지 않는다.

set -u
ZBX_ROOT="${1:-/usr/share/zabbix}"
ROUTING="${2:-$ZBX_ROOT/autoever/routing.php}"
MENU="$ZBX_ROOT/include/menu.inc.php"
D="$(date +%Y%m%d%H%M%S)"

lint() { command -v php >/dev/null 2>&1 && php -l "$1" >/dev/null 2>&1 || ! command -v php >/dev/null 2>&1; }

if [ -f "$ROUTING" ] && grep -q "agentconf" "$ROUTING"; then
	cp -p "$ROUTING" "$ROUTING.$D"
	grep -v "agentconf" "$ROUTING.$D" > "$ROUTING"
	lint "$ROUTING" && echo "routing.php 에서 제거 (백업: $ROUTING.$D)" || { cp -p "$ROUTING.$D" "$ROUTING"; echo "routing.php 문법 오류 → 되돌림. 손으로 지우세요."; }
fi

if [ -f "$MENU" ] && grep -q "agentconf.view" "$MENU"; then
	cp -p "$MENU" "$MENU.$D"
	# 메뉴 2줄: (new CMenuItem("에이전트 설정 일괄 변경")) / ->setAction('agentconf.view'),
	grep -v "에이전트 설정 일괄 변경\|agentconf.view" "$MENU.$D" > "$MENU"
	lint "$MENU" && echo "menu.inc.php 에서 제거 (백업: $MENU.$D)" || { cp -p "$MENU.$D" "$MENU"; echo "menu.inc.php 문법 오류 → 되돌림. 손으로 지우세요."; }
fi

rm -f "$ZBX_ROOT"/local/app/controllers/CControllerAgentConf*.php "$ZBX_ROOT"/local/app/controllers/CControllerAgentConf*.php.[0-9]* \
	"$ZBX_ROOT"/local/app/views/agentconf.*.php.[0-9]* "$ZBX_ROOT"/local/app/views/js/agentconf.view.js.php.[0-9]* \
	"$ZBX_ROOT"/local/app/views/agentconf.view.php \
	"$ZBX_ROOT"/local/app/views/agentconf.json.php \
	"$ZBX_ROOT"/local/app/views/js/agentconf.view.js.php
rm -rf "$ZBX_ROOT/agentconf"
echo "파일 제거 완료. (결과 저장 폴더 data_dir 은 남겨 둠)"
