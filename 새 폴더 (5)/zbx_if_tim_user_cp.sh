#!/usr/bin/env bash
# =============================================================================
# TIM 계정 연동 배치 (Zabbix 7.0 / PostgreSQL)
#   사용법: bash zbx_if_tim_user_cp.sh [--dry-run]
#     --dry-run : 대상만 로그로 보여 주고 Zabbix 계정과 TIM 표는 바꾸지 않는다.
#
# 하는 일 (5버전 zbx_if_tim_user_cp.sh 와 같은 규칙)
#   1) TIM 표(imaonl.if_tim_user)에서 complete_yn='N' 인 요청을 읽는다.
#        user_state='00' → Zabbix 계정 생성 (활성 그룹 8)
#        user_state='99' → Zabbix 계정 삭제
#      처리가 끝나면 complete_yn='Y', mod_dt=now() 로 바꾼다.
#   2) user_grant_yn 이 있는 요청을 읽는다.
#        'Y'(권한 회수) → 차단 그룹 12 로 이동
#        'N'(권한 복구) → 활성 그룹 8 로 이동
#      처리가 끝나면 user_grant_yn=NULL, mod_dt=now() 로 바꾼다.
#
# 준비
#   - 두 스크립트(이 파일, zbx_user60_disabled_cp.sh)를 같은 디렉터리에 둔다.
#   - 필요 명령: bash, psql, curl, jq, flock, openssl
#   - 환경변수 없이 `bash 이 파일`만으로 실행된다. 운영 값은 setup() 의
#     "서버 설정" 블록에서 고친다. 같은 이름의 환경변수가 있으면 그 값이 우선한다.
#   - 비밀번호: DB 와 API(Admin)는 5버전처럼 /etc/zabbix/pgpw.enc 를
#     /etc/zabbix/.key 로 복호화해서 쓴다.
#   - 신규 계정 초기 비밀번호는 서버 반입본의 ZBX_INITIAL_PASSWORD 줄에만 적는다
#     (저장소에는 비워 둔다).
#   - 그룹 이동(usrgrps)은 기존 소속 그룹 전체를 지정 그룹 하나로 교체한다 (5버전과 같음).
# =============================================================================

# sh 로 실행돼도 bash 로 다시 실행한다 (배열, [[ ]], <( ) 등 bash 문법을 쓰기 때문).
if [ -z "${BASH_VERSION:-}" ]; then exec bash "$0" "$@"; fi

# ----------------------------------------------------------------------------
# 공통 도구
# ----------------------------------------------------------------------------

# 로그: "시각 메시지" 를 표준오류로 출력한다. 파일로 남기려면 실행 시 2>> 로그파일.
log() { printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S%z')" "$*" >&2; }

# 실패: 메시지를 남기고 1 을 돌려준다. `조건 || fail "..."` 형태로 쓴다.
fail() { log "$*"; return 1; }

# DB 실행: SQL 은 표준입력(<<'SQL')으로 받는다.
#   -X 개인 설정(.psqlrc) 무시, -q 조용히, -A 정렬 없음, -t 머리글 없음, -w 비밀번호 묻지 않음
#   ON_ERROR_STOP=1 : SQL 오류 시 실패 코드로 끝낸다.
#   :"tim" / :"zbx" : SQL 안에서 스키마 이름으로 치환된다 (예: :"tim".if_tim_user).
db() {
    "$psql_bin" -X -qAtw -v ON_ERROR_STOP=1 -v "tim=$TIM_SCHEMA" -v "zbx=$ZBX_DB_SCHEMA" "$@"
}

# Zabbix API 호출: rpc 메서드명 <<< 'params(JSON)'
#   성공하면 result 부분만 JSON 으로 출력하고, 오류면 로그를 남기고 1 을 돌려준다.
rpc() {
    local method=$1 response
    # 비밀번호가 포함될 수 있는 요청 본문은 표준입력으로만 전달한다 (ps 명령에 보이지 않게).
    response=$(jq -c --arg method "$method" '{jsonrpc:"2.0",id:1,method:$method,params:.}' |
        # 인증 헤더는 curl 설정 파일(-K)로 넘긴다: 명령줄에 남지 않고, 구버전 curl에서도 동작한다.
        # ${insecure:+-k} : ZBX_API_INSECURE=1 이면 -k (5버전처럼 HTTPS 인증서 확인 안 함).
        curl -fsS ${insecure:+-k} --connect-timeout 10 --max-time 45 -H 'Content-Type: application/json-rpc' \
            -K <(if [[ -n $bearer ]]; then printf 'header = "Authorization: Bearer %s"\n' "$bearer"; fi) \
            --data-binary @- "$ZBX_API_URL") || return 1
    # 응답이 정상 JSON-RPC 이고 result 가 있으며 error 가 없을 때만 성공으로 본다.
    if ! jq -e '.jsonrpc=="2.0" and .id==1 and has("result") and (has("error")|not)' >/dev/null <<<"$response"; then
        log "$method 실패 $(jq -r '.error | [.code,.message,.data] | @tsv' <<<"$response")"
        return 1
    fi
    jq -c '.result' <<<"$response"
}

# 암호화 파일 복호화 (5버전과 같은 방식: openssl aes-256-cbc + 키 파일).
decrypt() {
    openssl enc -aes-256-cbc -d -in "$1" -pass "file:${ZBX_KEY_FILE:-/etc/zabbix/.key}"
}

# ----------------------------------------------------------------------------
# 시작 준비: 인자 확인, 중복 실행 방지, 설정값, DB/API 인증
# ----------------------------------------------------------------------------
setup() {
    # 인자는 없거나 --dry-run 하나만 허용한다.
    dry_run=0
    case "$#:${1:-}" in
        0:) ;;
        1:--dry-run) dry_run=1 ;;
        *) fail "사용법: bash ${0##*/} [--dry-run]"; return 2 ;;
    esac

    # 중복 실행 방지: 이 파일에 잠금을 건다. TIM 배치와 60일 배치가 같은 파일을 잠그므로
    # 둘이 동시에 돌지 않는다. 이미 실행 중이면 나중에 시작한 쪽이 바로 끝난다.
    exec 9<"${BASH_SOURCE[0]}"
    flock -n 9 || { fail '다른 계정 배치가 실행 중입니다.'; return 1; }

    # ---------------- 서버 설정 (환경변수가 없을 때 쓰는 값) ----------------
    # DB 접속 (5버전: psql -h 10.221.36.30 -p 25441 -U zabbix)
    : "${PGHOST:=10.221.36.30}" "${PGPORT:=25441}" "${PGUSER:=zabbix}" "${PGDATABASE:=zabbix}"
    # DB 접속 대기 시간(초), TIM 표 스키마, Zabbix 표 스키마
    : "${PGCONNECT_TIMEOUT:=10}" "${TIM_SCHEMA:=imaonl}" "${ZBX_DB_SCHEMA:=zabbix}"
    # Zabbix API 주소
    : "${ZBX_API_URL:=https://10.221.29.95/zabbix/api_jsonrpc.php}"
    : "${ZBX_API_USER:=Admin}"            # API 로그인 계정. 비밀번호는 pgpw.enc (5버전과 같음)
    : "${ZBX_API_TOKEN:=}"                # 값을 넣으면 로그인 대신 이 토큰을 쓴다 (선택)
    : "${ZBX_API_INSECURE:=1}"            # 1 = 5버전(curl -k)처럼 HTTPS 인증서 확인 안 함, 0 = 확인
    : "${ZBX_INITIAL_PASSWORD:=}"         # 신규 계정 초기 비밀번호(8자 이상). 서버 반입본에만 기입
    # 그룹: 활성 8 (생성·권한 복구), 차단 12 (권한 회수·60일 미접속)
    : "${ZBX_ACTIVE_GROUP_ID:=8}" "${ZBX_DISABLED_GROUP_ID:=12}"
    # 역할: TIM user_auth 1/2/3 → Zabbix 역할 ID (사용자/관리자/슈퍼 관리자)
    : "${ZBX_USER_ROLE_ID:=1}" "${ZBX_ADMIN_ROLE_ID:=2}" "${ZBX_SUPER_ROLE_ID:=3}"
    # -----------------------------------------------------------------------

    # jq가 env.* 로 읽으므로 export 한다 (비밀값을 명령줄 인자로 넘기지 않기 위해).
    export PGHOST PGPORT PGUSER PGDATABASE PGCONNECT_TIMEOUT ZBX_API_USER ZBX_INITIAL_PASSWORD
    insecure=''
    if [[ $ZBX_API_INSECURE == 1 ]]; then insecure=1; fi

    # psql 위치: 5버전 경로(/prod/postgres/bin/psql)가 있으면 그것을, 없으면 PATH 의 psql.
    psql_bin=${PSQL_BIN:-psql}
    if [[ -z ${PSQL_BIN:-} && -x /prod/postgres/bin/psql ]]; then psql_bin=/prod/postgres/bin/psql; fi

    # DB 비밀번호: 다른 방법(PGPASSWORD, PGPASSFILE, ~/.pgpass)이 없으면 pgpw.enc 를 복호화한다.
    if [[ -z ${PGPASSWORD:-} && -z ${PGPASSFILE:-} && ! -f ${HOME:-}/.pgpass && -f /etc/zabbix/pgpw.enc ]]; then
        PGPASSWORD=$(decrypt /etc/zabbix/pgpw.enc)
        export PGPASSWORD
    fi

    # API 버전 확인: 7.x 가 아니면 멈춘다 (5버전 API 와 필드 이름이 다르기 때문).
    local version
    bearer=''
    version=$(rpc apiinfo.version <<<'{}' | jq -er .)
    [[ $version == 7.* ]] || { fail "Zabbix 7 API 버전을 확인하세요 ($version)."; return 1; }

    # API 인증: 토큰이 있으면 토큰, 없으면 Admin + pgpw.enc 비밀번호로 로그인 (5버전과 같음).
    if [[ -n $ZBX_API_TOKEN ]]; then
        bearer=$ZBX_API_TOKEN
    else
        if [[ -z ${ZBX_API_PASSWORD:-} ]]; then ZBX_API_PASSWORD=$(decrypt /etc/zabbix/pgpw.enc); fi
        bearer=$(ZBX_API_PASSWORD="$ZBX_API_PASSWORD" jq -n '{username:env.ZBX_API_USER,password:env.ZBX_API_PASSWORD}' |
            rpc user.login | jq -er 'strings | select(length>0)')
        # 스크립트가 어떻게 끝나든(정상/오류) 마지막에 로그아웃해서 세션을 남기지 않는다.
        trap 'rpc user.logout <<<"[]" >/dev/null || log "API 로그아웃 실패"' EXIT
    fi

    # 설정 실수 방지: 활성 그룹과 차단 그룹이 같으면 멈춘다.
    [[ $ZBX_ACTIVE_GROUP_ID != "$ZBX_DISABLED_GROUP_ID" ]] || { fail '활성 및 비활성 그룹 ID가 같습니다.'; return 1; }
}

# ----------------------------------------------------------------------------
# Zabbix 쪽 확인·변경
# ----------------------------------------------------------------------------

# 그룹 확인: 그룹이 있는지, 성격이 맞는지 본다.
#   mode=disabled : 화면 접근 차단(gui_access=3) 또는 사용자 비활성(users_status=1) 이어야 한다.
#   mode=active   : 둘 다 아니어야 한다.
check_group() {
    local group=$1 mode=$2
    jq -n --arg g "$group" '{usrgrpids:[$g],output:["usrgrpid","gui_access","users_status"]}' |
        rpc usergroup.get |
        jq -e --arg mode "$mode" 'length==1 and
            ((.[0] | ((.gui_access|tostring)=="3" or (.users_status|tostring)=="1")) == ($mode=="disabled"))' >/dev/null ||
        fail "그룹 $group 의 존재 여부와 접근 설정을 확인하세요 ($mode)."
}

# 사용자 조회: 로그인명으로 API 에서 찾고, DB 의 users 표와 같은 사람인지 대조한다.
#   출력: {"userid","username","roleid","name","usrgrps":[...]} / 없으면 {}
lookup_user() {
    local current db_uid
    current=$(jq -n --arg u "$1" '{filter:{username:[$u]},output:["userid","username","roleid","name"],selectUsrgrps:["usrgrpid"]}' |
        rpc user.get | jq -ce --arg u "$1" 'map(select(.username==$u)) |
            if length<=1 then .[0] // {} else error("duplicate username") end') || return 1
    # API 권한 부족으로 빈 목록이 반환되더라도 삭제 완료로 기록하지 않는다.
    # (DB 에는 있는데 API 에서 안 보이면 "없는 계정"으로 착각하지 않도록 DB 와 대조)
    db_uid=$(db -v "login=$1" <<'SQL'
SELECT userid FROM :"zbx".users WHERE username=:'login';
SQL
) || return 1
    [[ $(jq -r '.userid // empty' <<<"$current") == "$db_uid" ]] ||
        { fail 'DB와 API가 같은 계정을 가리키는지, API 계정에 조회 권한이 있는지 확인하세요.'; return 1; }
    printf '%s\n' "$current"
}

# 그룹 이동: 사용자의 소속 그룹을 지정 그룹 하나로 교체한다 (5버전 user.update usrgrps 와 같음).
move_group() {
    local uid=$1 group=$2
    jq -n --arg id "$uid" --arg g "$group" '{userid:$id,usrgrps:[{usrgrpid:$g}]}' |
        rpc user.update | jq -e --arg id "$uid" '.userids==[$id]' >/dev/null
}

# 여러 행 처리: 행마다 callback 을 따로 실행한다.
# 한 계정의 오류가 다음 계정의 처리를 막지 않게 하되, cron에는 실패를 반환한다.
#   (실패한 행은 TIM 에 완료 표시가 안 되므로 다음 실행 때 다시 시도된다)
process_rows() {
    local callback=$1 rows=$2 row rc
    while IFS= read -r row; do
        [[ -n $row ]] || continue
        set +e
        (set -e; "$callback" "$row")   # 하위 셸: 이 행에서 오류가 나도 여기서만 끝난다
        rc=$?
        set -e
        if ((rc)); then failures=$((failures+1)); log "처리 실패 $row"; fi
    done <<<"$rows"
}

# ----------------------------------------------------------------------------
# TIM 표 읽기·쓰기
#   각 행은 위치(ctid)와 수정 버전(xmin)을 같이 읽어 둔다. 처리하는 사이에 TIM 쪽에서
#   그 행이 바뀌면 ctid/xmin 이 달라지므로, 새 요청을 "완료"로 덮어쓰지 않는다.
# ----------------------------------------------------------------------------

# 처리 직전 확인: 읽은 뒤로 TIM 행이 바뀌지 않았는지 본다.
tim_row_current() {
    local row=$1 found
    found=$(db -v "tid=$(jq -r .tid <<<"$row")" -v "ver=$(jq -r .version <<<"$row")" <<'SQL'
SELECT 1 FROM :"tim".if_tim_user WHERE ctid=:'tid'::tid AND xmin::text=:'ver';
SQL
)
    [[ $found == 1 ]] || fail '조회 이후 TIM 요청이 변경되었습니다. 다음 배치에서 다시 확인합니다.'
}

# 처리 대상 읽기: 한 행을 JSON 한 줄로 출력한다.
#   phase=account : 생성(00)·삭제(99) 요청 중 미완료(complete_yn='N')
#   phase=group   : 권한 회수/복구(user_grant_yn Y/N) 요청 중
#                   - 아직 생성·삭제가 끝나지 않은 행은 빼고
#                   - Zabbix 에 실제로 있는 계정만 (5버전: users 표와 조인)
tim_rows() {
    db -v "phase=$1" <<'SQL'
SELECT json_build_object('username',t.user_id::text,'name',coalesce(t.user_name,''),
           'auth',t.user_auth::text,'state',t.user_state,'grant',t.user_grant_yn,
           'tid',t.ctid::text,'version',t.xmin::text)
FROM :"tim".if_tim_user t
WHERE (:'phase'='account' AND t.complete_yn='N' AND t.user_state IN ('00','99'))
   OR (:'phase'='group' AND t.user_grant_yn IN ('Y','N')
       AND (t.complete_yn='N' AND t.user_state IN ('00','99')) IS NOT TRUE
       AND EXISTS (SELECT 1 FROM :"zbx".users u WHERE u.username=t.user_id))
ORDER BY t.user_state, t.user_id;  -- 5버전처럼 생성(00)을 삭제(99)보다 먼저 처리
SQL
}

# 완료 기록: 처리한 행에만 완료 표시를 한다 (읽은 뒤 바뀐 행이면 실패로 남김).
#   account → complete_yn='Y'
#   group   → user_grant_yn=NULL
#   둘 다 mod_dt=now()
acknowledge() {
    local row=$1 phase=$2 updated
    updated=$(db -v "tid=$(jq -r .tid <<<"$row")" -v "ver=$(jq -r .version <<<"$row")" -v "phase=$phase" <<'SQL'
UPDATE :"tim".if_tim_user
SET mod_dt=now(),
    complete_yn=CASE WHEN :'phase'='account' THEN 'Y' ELSE complete_yn END,
    user_grant_yn=CASE WHEN :'phase'='group' THEN NULL ELSE user_grant_yn END
WHERE ctid=:'tid'::tid AND xmin::text=:'ver'
RETURNING 1;
SQL
)
    [[ $updated == 1 ]] || fail '처리 중 TIM 원본 행이 변경되었습니다. 다음 배치에서 다시 확인합니다.'
}

# ----------------------------------------------------------------------------
# 요청 한 건 처리
# ----------------------------------------------------------------------------

# 생성(00) / 삭제(99) 한 건
sync_account() {
    local row=$1 user current uid role auth name
    user=$(jq -er '.username | strings | select(length>0)' <<<"$row")
    current=$(lookup_user "$user")                 # 지금 Zabbix 에 있는지
    uid=$(jq -r '.userid // empty' <<<"$current")  # 있으면 userid, 없으면 빈 값
    tim_row_current "$row"

    if [[ $(jq -r .state <<<"$row") == 99 ]]; then
        # ---- 삭제 ----
        # 계정이 있으면 지우고, 이미 없으면 완료 표시만 한다.
        log "삭제 대상 $(jq -c .username <<<"$row")"
        if [[ -n $uid && $dry_run == 0 ]]; then
            jq -n --arg id "$uid" '[$id]' | rpc user.delete | jq -e --arg id "$uid" '.userids==[$id]' >/dev/null
        fi
    else
        # ---- 생성 ----
        # TIM 권한(user_auth 1/2/3) → Zabbix 역할. 5버전의 type 1/2/3 과 같은 뜻이다.
        auth=$(jq -r .auth <<<"$row")
        case "$auth" in
            1) role=$ZBX_USER_ROLE_ID ;;
            2) role=$ZBX_ADMIN_ROLE_ID ;;
            3) role=$ZBX_SUPER_ROLE_ID ;;
            *) fail "지원하지 않는 TIM user_auth 값 $auth"; return 1 ;;
        esac
        # 역할 ID 설정이 잘못돼 엉뚱한 권한을 주지 않도록, 역할 유형이 TIM 권한과 같은지 확인한다.
        jq -n --arg r "$role" '{roleids:[$r],output:["type"]}' | rpc role.get |
            jq -e --arg a "$auth" 'length==1 and (.[0].type|tostring)==$a' >/dev/null ||
            { fail "역할 $role 과 TIM 권한 $auth 매핑을 확인하세요."; return 1; }
        name=$(jq -r .name <<<"$row")
        log "생성 대상 $(jq -c .username <<<"$row") (역할 $role)"
        # dry-run 에서는 계정을 만들지 않으므로 그룹 단계에서 안 보인다. 결과만 미리 알려 준다.
        if (( dry_run )) && [[ $(jq -r .grant <<<"$row") == Y ]]; then
            log "생성 완료 후 회수 요청에 따라 그룹 $ZBX_DISABLED_GROUP_ID 로 이동"
        fi
        if [[ -n $uid ]]; then
            # 이미 있는 계정: 지난번에 만들고 완료 표시만 못 한 경우라면(이름·역할·그룹이 같으면)
            # 완료 표시만 한다. 다른 계정과 이름이 겹친 것이면 실패로 남긴다.
            jq -e --arg n "$name" --arg r "$role" --arg g "$ZBX_ACTIVE_GROUP_ID" \
                '.name==$n and .roleid==$r and [.usrgrps[].usrgrpid]==[$g]' >/dev/null <<<"$current" ||
                { fail '동일 로그인명의 기존 계정과 생성 요청이 다릅니다.'; return 1; }
        elif (( ! dry_run )); then
            # 새 계정: 로그인명 = TIM user_id, 이름 = user_name, 활성 그룹, 초기 비밀번호
            [[ -n $ZBX_INITIAL_PASSWORD ]] ||
                { fail '스크립트 서버 설정의 ZBX_INITIAL_PASSWORD(초기 비밀번호)를 채우세요.'; return 1; }
            jq -n --arg u "$user" --arg n "$name" --arg r "$role" --arg g "$ZBX_ACTIVE_GROUP_ID" \
                '{username:$u,name:$n,roleid:$r,passwd:env.ZBX_INITIAL_PASSWORD,usrgrps:[{usrgrpid:$g}]}' |
                rpc user.create | jq -e '.userids | length==1 and (.[0]|test("^[1-9][0-9]*$"))' >/dev/null
        fi
    fi
    # 여기까지 오류 없이 왔으면 TIM 에 완료 표시 (dry-run 은 건너뜀)
    if (( ! dry_run )); then acknowledge "$row" account; fi
}

# 권한 회수(Y) / 복구(N) 한 건
sync_group() {
    local row=$1 user current uid group=$ZBX_ACTIVE_GROUP_ID
    user=$(jq -er '.username | strings | select(length>0)' <<<"$row")
    current=$(lookup_user "$user")
    uid=$(jq -er '.userid' <<<"$current")
    tim_row_current "$row"
    # Y = 회수 → 차단 그룹(12), N = 복구 → 활성 그룹(8)
    if [[ $(jq -r .grant <<<"$row") == Y ]]; then group=$ZBX_DISABLED_GROUP_ID; fi
    log "그룹 변경 대상 $(jq -c .username <<<"$row") → $group"
    if (( ! dry_run )); then
        # 이미 그 그룹 하나에만 속해 있으면 API 호출 없이 완료 표시만 한다.
        if ! jq -e --arg g "$group" '[.usrgrps[].usrgrpid]==[$g]' >/dev/null <<<"$current"; then
            move_group "$uid" "$group"
        fi
        acknowledge "$row" group
    fi
}

# ----------------------------------------------------------------------------
# 실행 순서
#   이 파일을 직접 실행했을 때만 돈다. 60일 배치가 이 파일을 source 로 읽을 때는
#   위의 함수만 가져가고 여기는 실행하지 않는다.
# ----------------------------------------------------------------------------
if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    set -euo pipefail                            # 오류·미정의 변수·파이프 실패 시 멈춤
    setup "$@"                                   # 설정, 잠금, DB/API 인증
    check_group "$ZBX_ACTIVE_GROUP_ID" active    # 그룹 8 확인
    check_group "$ZBX_DISABLED_GROUP_ID" disabled  # 그룹 12 확인
    failures=0
    rows=$(tim_rows account)                     # 1단계: 생성·삭제
    process_rows sync_account "$rows"
    rows=$(tim_rows group)                       # 2단계: 권한 회수·복구 (1단계 결과 반영 후 다시 조회)
    process_rows sync_group "$rows"
    log "TIM 배치 종료 (실패 $failures건)"
    (( failures == 0 ))                          # 한 건이라도 실패하면 종료 코드 1
fi
