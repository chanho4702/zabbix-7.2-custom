#!/usr/bin/env bash
# Zabbix 7.0 / PostgreSQL. bash zbx_user60_disabled_cp.sh [--dry-run]
# 접속/인증 설정은 같은 경로의 zbx_if_tim_user_cp.sh 의 "서버 설정" 블록을 그대로 쓴다.
# 생성 감사 기록이 60일보다 오래되었고 그동안 접속하지 않은 계정만 그룹을 교체한다.
if [ -z "${BASH_VERSION:-}" ]; then exec bash "$0" "$@"; fi
set -euo pipefail
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)/zbx_if_tim_user_cp.sh"

inactive_rows() {
    db -v "target=${1:-0}" -v "disabled=$ZBX_DISABLED_GROUP_ID" <<'SQL'
WITH cutoff AS (SELECT extract(epoch FROM now() - interval '60 days')::bigint AS ts)
SELECT json_build_object('userid',u.userid::text,'username',u.username)
FROM :"zbx".users u CROSS JOIN cutoff
WHERE u.userid<>1 AND (:'target'::bigint=0 OR u.userid=:'target'::bigint)
  AND EXISTS (SELECT 1 FROM :"zbx".auditlog a
              WHERE a.resourcetype=0 AND a.action=0 AND a.resourceid=u.userid AND a.clock<cutoff.ts)
  AND NOT EXISTS (SELECT 1 FROM :"zbx".auditlog a
                  WHERE a.resourcetype=0 AND a.action IN (8,9) AND a.userid=u.userid AND a.clock>=cutoff.ts)
  -- 5버전 로그인 코드 3은 성공·실패를 모두 남겼다. 7버전은 성공 8, 실패 9.
  AND NOT EXISTS (SELECT 1 FROM :"zbx".sessions s WHERE s.userid=u.userid AND s.lastaccess>=cutoff.ts)
  AND (NOT EXISTS (SELECT 1 FROM :"zbx".users_groups g WHERE g.userid=u.userid AND g.usrgrpid=:'disabled'::bigint)
       OR EXISTS (SELECT 1 FROM :"zbx".users_groups g WHERE g.userid=u.userid AND g.usrgrpid<>:'disabled'::bigint))
ORDER BY u.userid;
SQL
}

disable_inactive() {
    local row=$1 uid user current eligible
    uid=$(jq -er .userid <<<"$row")
    user=$(jq -er .username <<<"$row")
    current=$(lookup_user "$user")
    jq -e --arg id "$uid" '.userid==$id' >/dev/null <<<"$current" ||
        { fail "DB와 API의 사용자 ID가 다릅니다 ($uid)."; return 1; }
    log "60일 미접속 대상 $row → 그룹 $ZBX_DISABLED_GROUP_ID"
    if (( ! dry_run )); then
        eligible=$(inactive_rows "$uid")
        if [[ $eligible == "$row" ]]; then move_group "$uid" "$ZBX_DISABLED_GROUP_ID"; fi
    fi
}

setup "$@"
check_group "$ZBX_DISABLED_GROUP_ID" disabled
failures=0
rows=$(inactive_rows)
process_rows disable_inactive "$rows"
log "60일 미접속 배치 종료 (실패 $failures건)"
(( failures == 0 ))
