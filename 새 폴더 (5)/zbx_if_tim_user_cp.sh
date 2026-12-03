#!/usr/bin/env bash
# Zabbix 7.0 / PostgreSQL. bash zbx_if_tim_user_cp.sh [--dry-run]
# 두 스크립트를 같은 디렉터리에 배치한다. 필요 명령: bash, psql, curl, jq, flock, openssl.
# 환경변수 없이 `bash 이 파일`만으로 실행된다. 운영 값은 setup()의 "서버 설정" 블록에서 고친다.
# 같은 이름의 환경변수가 있으면 그 값이 우선한다.
# 비밀번호: DB와 API(Admin)는 5버전처럼 /etc/zabbix/pgpw.enc를 /etc/zabbix/.key로 복호화한다.
# 신규 계정 초기 비밀번호는 서버 반입본의 ZBX_INITIAL_PASSWORD 줄에만 적는다 (저장소에는 비워 둔다).
# 그룹 이동(usrgrps)은 기존 소속 그룹 전체를 지정 그룹 하나로 교체한다 (5버전과 같음).
if [ -z "${BASH_VERSION:-}" ]; then exec bash "$0" "$@"; fi

log() { printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S%z')" "$*" >&2; }
fail() { log "$*"; return 1; }

db() {
    "$psql_bin" -X -qAtw -v ON_ERROR_STOP=1 -v "tim=$TIM_SCHEMA" -v "zbx=$ZBX_DB_SCHEMA" "$@"
}

rpc() {
    local method=$1 response
    # 비밀번호가 포함될 수 있는 요청 본문은 표준입력으로만 전달한다.
    response=$(jq -c --arg method "$method" '{jsonrpc:"2.0",id:1,method:$method,params:.}' |
        # 인증 헤더는 curl 설정 파일(-K)로 넘긴다: 명령줄에 남지 않고, 구버전 curl에서도 동작한다.
        curl -fsS ${insecure:+-k} --connect-timeout 10 --max-time 45 -H 'Content-Type: application/json-rpc' \
            -K <(if [[ -n $bearer ]]; then printf 'header = "Authorization: Bearer %s"\n' "$bearer"; fi) \
            --data-binary @- "$ZBX_API_URL") || return 1
    if ! jq -e '.jsonrpc=="2.0" and .id==1 and has("result") and (has("error")|not)' >/dev/null <<<"$response"; then
        log "$method 실패 $(jq -r '.error | [.code,.message,.data] | @tsv' <<<"$response")"
        return 1
    fi
    jq -c '.result' <<<"$response"
}

decrypt() {
    openssl enc -aes-256-cbc -d -in "$1" -pass "file:${ZBX_KEY_FILE:-/etc/zabbix/.key}"
}

setup() {
    dry_run=0
    case "$#:${1:-}" in
        0:) ;;
        1:--dry-run) dry_run=1 ;;
        *) fail "사용법: bash ${0##*/} [--dry-run]"; return 2 ;;
    esac
    # 같은 설치 경로의 두 cron 작업을 직렬화한다.
    exec 9<"${BASH_SOURCE[0]}"
    flock -n 9 || { fail '다른 계정 배치가 실행 중입니다.'; return 1; }
    # ---------------- 서버 설정 (환경변수가 없을 때 쓰는 값) ----------------
    : "${PGHOST:=10.221.36.30}" "${PGPORT:=25441}" "${PGUSER:=zabbix}" "${PGDATABASE:=zabbix}"
    : "${PGCONNECT_TIMEOUT:=10}" "${TIM_SCHEMA:=imaonl}" "${ZBX_DB_SCHEMA:=zabbix}"
    : "${ZBX_API_URL:=https://10.221.29.95/zabbix/api_jsonrpc.php}"
    : "${ZBX_API_USER:=Admin}"            # API 로그인 계정. 비밀번호는 pgpw.enc (5버전과 같음)
    : "${ZBX_API_TOKEN:=}"                # 값을 넣으면 로그인 대신 이 토큰을 쓴다 (선택)
    : "${ZBX_API_INSECURE:=1}"            # 1 = 5버전(curl -k)처럼 HTTPS 인증서 확인 안 함, 0 = 확인
    : "${ZBX_INITIAL_PASSWORD:=}"         # 신규 계정 초기 비밀번호(8자 이상). 서버 반입본에만 기입
    : "${ZBX_ACTIVE_GROUP_ID:=8}" "${ZBX_DISABLED_GROUP_ID:=12}"
    : "${ZBX_USER_ROLE_ID:=1}" "${ZBX_ADMIN_ROLE_ID:=2}" "${ZBX_SUPER_ROLE_ID:=3}"
    # -----------------------------------------------------------------------
    # jq가 env.* 로 읽으므로 export 한다 (비밀값을 명령줄 인자로 넘기지 않기 위해).
    export PGHOST PGPORT PGUSER PGDATABASE PGCONNECT_TIMEOUT ZBX_API_USER ZBX_INITIAL_PASSWORD
    insecure=''
    if [[ $ZBX_API_INSECURE == 1 ]]; then insecure=1; fi
    psql_bin=${PSQL_BIN:-psql}
    if [[ -z ${PSQL_BIN:-} && -x /prod/postgres/bin/psql ]]; then psql_bin=/prod/postgres/bin/psql; fi
    if [[ -z ${PGPASSWORD:-} && -z ${PGPASSFILE:-} && ! -f ${HOME:-}/.pgpass && -f /etc/zabbix/pgpw.enc ]]; then
        PGPASSWORD=$(decrypt /etc/zabbix/pgpw.enc)
        export PGPASSWORD
    fi
    local version
    bearer=''
    version=$(rpc apiinfo.version <<<'{}' | jq -er .)
    [[ $version == 7.* ]] || { fail "Zabbix 7 API 버전을 확인하세요 ($version)."; return 1; }
    if [[ -n $ZBX_API_TOKEN ]]; then
        bearer=$ZBX_API_TOKEN
    else
        if [[ -z ${ZBX_API_PASSWORD:-} ]]; then ZBX_API_PASSWORD=$(decrypt /etc/zabbix/pgpw.enc); fi
        bearer=$(ZBX_API_PASSWORD="$ZBX_API_PASSWORD" jq -n '{username:env.ZBX_API_USER,password:env.ZBX_API_PASSWORD}' |
            rpc user.login | jq -er 'strings | select(length>0)')
        trap 'rpc user.logout <<<"[]" >/dev/null || log "API 로그아웃 실패"' EXIT
    fi
    [[ $ZBX_ACTIVE_GROUP_ID != "$ZBX_DISABLED_GROUP_ID" ]] || { fail '활성 및 비활성 그룹 ID가 같습니다.'; return 1; }
}

check_group() {
    local group=$1 mode=$2
    jq -n --arg g "$group" '{usrgrpids:[$g],output:["usrgrpid","gui_access","users_status"]}' |
        rpc usergroup.get |
        jq -e --arg mode "$mode" 'length==1 and
            ((.[0] | ((.gui_access|tostring)=="3" or (.users_status|tostring)=="1")) == ($mode=="disabled"))' >/dev/null ||
        fail "그룹 $group 의 존재 여부와 접근 설정을 확인하세요 ($mode)."
}

lookup_user() {
    local current db_uid
    current=$(jq -n --arg u "$1" '{filter:{username:[$u]},output:["userid","username","roleid","name"],selectUsrgrps:["usrgrpid"]}' |
        rpc user.get | jq -ce --arg u "$1" 'map(select(.username==$u)) |
            if length<=1 then .[0] // {} else error("duplicate username") end') || return 1
    # API 권한 부족으로 빈 목록이 반환되더라도 삭제 완료로 기록하지 않는다.
    db_uid=$(db -v "login=$1" <<'SQL'
SELECT userid FROM :"zbx".users WHERE username=:'login';
SQL
) || return 1
    [[ $(jq -r '.userid // empty' <<<"$current") == "$db_uid" ]] ||
        { fail 'DB와 API가 같은 계정을 가리키는지, API 계정에 조회 권한이 있는지 확인하세요.'; return 1; }
    printf '%s\n' "$current"
}

move_group() {
    local uid=$1 group=$2
    jq -n --arg id "$uid" --arg g "$group" '{userid:$id,usrgrps:[{usrgrpid:$g}]}' |
        rpc user.update | jq -e --arg id "$uid" '.userids==[$id]' >/dev/null
}

# 한 계정의 오류가 다음 계정의 처리를 막지 않게 하되, cron에는 실패를 반환한다.
process_rows() {
    local callback=$1 rows=$2 row rc
    while IFS= read -r row; do
        [[ -n $row ]] || continue
        set +e
        (set -e; "$callback" "$row")
        rc=$?
        set -e
        if ((rc)); then failures=$((failures+1)); log "처리 실패 $row"; fi
    done <<<"$rows"
}

tim_row_current() {
    local row=$1 found
    found=$(db -v "tid=$(jq -r .tid <<<"$row")" -v "ver=$(jq -r .version <<<"$row")" <<'SQL'
SELECT 1 FROM :"tim".if_tim_user WHERE ctid=:'tid'::tid AND xmin::text=:'ver';
SQL
)
    [[ $found == 1 ]] || fail '조회 이후 TIM 요청이 변경되었습니다. 다음 배치에서 다시 확인합니다.'
}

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

sync_account() {
    local row=$1 user current uid role auth name
    user=$(jq -er '.username | strings | select(length>0)' <<<"$row")
    current=$(lookup_user "$user")
    uid=$(jq -r '.userid // empty' <<<"$current")
    tim_row_current "$row"
    if [[ $(jq -r .state <<<"$row") == 99 ]]; then
        log "삭제 대상 $(jq -c .username <<<"$row")"
        if [[ -n $uid && $dry_run == 0 ]]; then
            jq -n --arg id "$uid" '[$id]' | rpc user.delete | jq -e --arg id "$uid" '.userids==[$id]' >/dev/null
        fi
    else
        auth=$(jq -r .auth <<<"$row")
        case "$auth" in
            1) role=$ZBX_USER_ROLE_ID ;;
            2) role=$ZBX_ADMIN_ROLE_ID ;;
            3) role=$ZBX_SUPER_ROLE_ID ;;
            *) fail "지원하지 않는 TIM user_auth 값 $auth"; return 1 ;;
        esac
        jq -n --arg r "$role" '{roleids:[$r],output:["type"]}' | rpc role.get |
            jq -e --arg a "$auth" 'length==1 and (.[0].type|tostring)==$a' >/dev/null ||
            { fail "역할 $role 과 TIM 권한 $auth 매핑을 확인하세요."; return 1; }
        name=$(jq -r .name <<<"$row")
        log "생성 대상 $(jq -c .username <<<"$row") (역할 $role)"
        if (( dry_run )) && [[ $(jq -r .grant <<<"$row") == Y ]]; then
            log "생성 완료 후 회수 요청에 따라 그룹 $ZBX_DISABLED_GROUP_ID 로 이동"
        fi
        if [[ -n $uid ]]; then
            jq -e --arg n "$name" --arg r "$role" --arg g "$ZBX_ACTIVE_GROUP_ID" \
                '.name==$n and .roleid==$r and [.usrgrps[].usrgrpid]==[$g]' >/dev/null <<<"$current" ||
                { fail '동일 로그인명의 기존 계정과 생성 요청이 다릅니다.'; return 1; }
        elif (( ! dry_run )); then
            [[ -n $ZBX_INITIAL_PASSWORD ]] ||
                { fail '스크립트 서버 설정의 ZBX_INITIAL_PASSWORD(초기 비밀번호)를 채우세요.'; return 1; }
            jq -n --arg u "$user" --arg n "$name" --arg r "$role" --arg g "$ZBX_ACTIVE_GROUP_ID" \
                '{username:$u,name:$n,roleid:$r,passwd:env.ZBX_INITIAL_PASSWORD,usrgrps:[{usrgrpid:$g}]}' |
                rpc user.create | jq -e '.userids | length==1 and (.[0]|test("^[1-9][0-9]*$"))' >/dev/null
        fi
    fi
    if (( ! dry_run )); then acknowledge "$row" account; fi
}

sync_group() {
    local row=$1 user current uid group=$ZBX_ACTIVE_GROUP_ID
    user=$(jq -er '.username | strings | select(length>0)' <<<"$row")
    current=$(lookup_user "$user")
    uid=$(jq -er '.userid' <<<"$current")
    tim_row_current "$row"
    if [[ $(jq -r .grant <<<"$row") == Y ]]; then group=$ZBX_DISABLED_GROUP_ID; fi
    log "그룹 변경 대상 $(jq -c .username <<<"$row") → $group"
    if (( ! dry_run )); then
        if ! jq -e --arg g "$group" '[.usrgrps[].usrgrpid]==[$g]' >/dev/null <<<"$current"; then
            move_group "$uid" "$group"
        fi
        acknowledge "$row" group
    fi
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    set -euo pipefail
    setup "$@"
    check_group "$ZBX_ACTIVE_GROUP_ID" active
    check_group "$ZBX_DISABLED_GROUP_ID" disabled
    failures=0
    rows=$(tim_rows account)
    process_rows sync_account "$rows"
    rows=$(tim_rows group)
    process_rows sync_group "$rows"
    log "TIM 배치 종료 (실패 $failures건)"
    (( failures == 0 ))
fi
