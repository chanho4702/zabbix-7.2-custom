#!/usr/bin/env bash
# =============================================================================
# 60일 미접속 계정 처리 배치 (Zabbix 7.0 / PostgreSQL)
#   사용법: bash zbx_user60_disabled_cp.sh [--dry-run]
#     --dry-run : 대상만 로그로 보여 주고 그룹은 바꾸지 않는다.
#
# 하는 일 (5버전 zbx_user60_disabled_cp.sh 와 같은 규칙)
#   만든 지 60일이 넘었고, 최근 60일 동안 한 번도 접속하지 않은 계정을
#   차단 그룹(12) 하나로 옮긴다.
#
# 접속/인증 설정은 같은 경로의 zbx_if_tim_user_cp.sh 의 "서버 설정" 블록을 그대로 쓴다.
# 생성 감사 기록이 60일보다 오래되었고 그동안 접속하지 않은 계정만 그룹을 교체한다.
# =============================================================================

# sh 로 실행돼도 bash 로 다시 실행한다.
if [ -z "${BASH_VERSION:-}" ]; then exec bash "$0" "$@"; fi
set -euo pipefail

# TIM 배치 파일에서 공통 함수(setup, db, rpc, lookup_user, move_group 등)와 설정을 가져온다.
# (그 파일의 실행 부분은 source 로 읽을 때 돌지 않는다)
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)/zbx_if_tim_user_cp.sh"

# 미접속 대상 조회: 대상 한 명당 {"userid","username"} JSON 한 줄.
#   인자 없음(0) : 전체 대상
#   인자 userid  : 그 사람만 다시 확인 (실제로 옮기기 직전에 한 번 더 확인할 때)
# 조건 (모두 만족해야 대상)
#   - Admin(userid 1)은 제외
#   - 계정 생성 감사기록(resourcetype 0=사용자, action 0=추가)이 60일보다 오래됨
#       (5버전: auditlog action=0 resourcetype=0 clock < 60일 전)
#   - 최근 60일 동안 로그인 감사기록이 없음
#       (5버전 로그인 코드 3 = 7버전 성공 8 + 실패 9)
#   - 최근 60일 동안 세션 사용(sessions.lastaccess)도 없음
#       (오래 켜 둔 화면처럼 로그인 없이 계속 쓰는 경우를 접속으로 본다)
#   - 이미 차단 그룹 하나에만 속한 계정은 제외 (다시 옮길 필요 없음)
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

# 대상 한 명 처리
disable_inactive() {
    local row=$1 uid user current eligible
    uid=$(jq -er .userid <<<"$row")
    user=$(jq -er .username <<<"$row")
    # DB 에서 찾은 사람과 API 로 바꿀 사람이 같은지 대조한다.
    current=$(lookup_user "$user")
    jq -e --arg id "$uid" '.userid==$id' >/dev/null <<<"$current" ||
        { fail "DB와 API의 사용자 ID가 다릅니다 ($uid)."; return 1; }
    log "60일 미접속 대상 $row → 그룹 $ZBX_DISABLED_GROUP_ID"
    if (( ! dry_run )); then
        # 목록을 뽑은 뒤 그 사이에 로그인했을 수 있으므로, 옮기기 직전에 조건을 한 번 더 확인한다.
        eligible=$(inactive_rows "$uid")
        if [[ $eligible == "$row" ]]; then move_group "$uid" "$ZBX_DISABLED_GROUP_ID"; fi
    fi
}

# ---- 실행 순서 ----
setup "$@"                                       # 설정, 잠금(TIM 배치와 동시 실행 방지), DB/API 인증
check_group "$ZBX_DISABLED_GROUP_ID" disabled    # 그룹 12 확인
failures=0
rows=$(inactive_rows)                            # 대상 전체 조회
process_rows disable_inactive "$rows"            # 한 명씩 처리 (한 명 실패해도 계속)
log "60일 미접속 배치 종료 (실패 $failures건)"
(( failures == 0 ))                              # 한 건이라도 실패하면 종료 코드 1
