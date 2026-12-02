# Zabbix 7 계정 관리 배치

[TIM 계정 연동](./zbx_if_tim_user_cp.sh)은 계정 관리 시스템의 생성·삭제·권한 회수·복구 요청을 Zabbix에 반영한다. [60일 미접속 처리](./zbx_user60_disabled_cp.sh)는 장기 미접속 계정을 지정 그룹으로 이동한다. 두 배치는 PostgreSQL에서 대상을 조회하고, Zabbix 계정 변경은 API로 수행한다. 검증 환경은 Zabbix 7.0.26과 PostgreSQL 16이다.

## 기존 배치에서 달라진 점

| 항목 | 기존 배치(사진 기준) | 7.0.26용 배치 |
|---|---|---|
| 사용자 생성 | `alias`에 로그인명을 넣고 `type`에 TIM 권한 값을 전달 | `username`을 쓰고 TIM 권한에 맞는 `roleid`를 조회·검증한다. 고정 초기 비밀번호는 `ZBX_INITIAL_PASSWORD`로 분리했다. |
| API 인증과 통신 | `user.login`에 `user`를 전달하고, 이후 요청 본문의 `auth`에 세션 값을 넣음. `curl -k` 사용 | API 토큰 또는 `username` 기반 로그인을 지원하고 인증값을 Bearer 헤더에 전달한다. HTTPS 인증서를 검증하므로 사설 CA를 쓰는 환경은 CA 인증서 경로를 지정한다. |
| 삭제와 완료 처리 | 삭제할 사용자 ID를 한 요청으로 모아 보내고 응답의 ID가 있으면 대상 행을 일괄 완료 처리 | 사용자별로 DB와 API의 ID를 대조하고 응답을 확인한다. 처리 중 원본 행이 바뀌면 새 요청을 완료로 덮어쓰지 않는다. |
| 미접속 판정 | 로그인 감사 코드 `3`과 생성 당시 로그인명으로 조회 | 7버전 로그인 성공 코드 `8`과 생성 대상의 `userid`를 사용한다. 최근 세션 활동도 확인해 로그인명이 바뀌었거나 장시간 접속 중인 계정을 구분한다. |
| 실행과 로그 | 요청·응답 및 인증 결과를 작업 파일에 남기고 처리 로그를 개별 파일에 기록 | 요청·응답을 파이프로 전달하고 처리 내역을 표준 오류에 쓴다. `--dry-run`으로 대상을 확인할 수 있고, 두 배치가 동시에 실행되면 나중 실행이 종료된다. |

사진에 있던 생성·삭제 상태 코드(`00`·`99`), 회수·복구 방향(`Y`·`N`), 기본 그룹(`12`·`8`), 미접속 기준 60일은 유지했다.

## 처음 실행할 때

1. 두 `.sh` 파일을 Linux 서버의 같은 디렉터리에 둔다. 미접속 배치가 TIM 스크립트의 접속·인증 함수를 읽으므로 파일 이름도 유지한다. 실행 계정에는 Bash, `psql`, `curl`, `jq`, `flock`이 필요하다. 기존 암호화 파일을 사용하면 `openssl`도 필요하다.
2. 아래 표에 따라 DB·API 접속 정보와 역할·그룹 ID를 설정한다. 두 접속 대상은 같은 Zabbix 인스턴스여야 한다. **그룹 이동은 기존 소속 그룹 전체를 지정 그룹 하나로 교체한다.** 기본 설치에서 그룹 12는 프런트엔드 접근을 차단한다. 계정 자체를 비활성화하려는 환경에서는 사용자 상태가 비활성인 그룹의 ID를 지정한다.
3. 두 파일이 있는 디렉터리에서 다음 명령으로 대상을 미리 본다. `--dry-run`은 DB와 API에 접속해 대상·역할·그룹을 조회하며, 사용자 변경과 TIM 완료 처리를 건너뛴다.

```bash
bash zbx_if_tim_user_cp.sh --dry-run
bash zbx_user60_disabled_cp.sh --dry-run
```

대상과 그룹을 확인한 후 실제로 반영할 배치만 실행한다. `--dry-run`을 생략하면 TIM의 삭제 요청도 실제로 처리된다.

```bash
bash zbx_if_tim_user_cp.sh
bash zbx_user60_disabled_cp.sh
```

## 접속 및 권한 설정

설정값은 배치를 실행하는 프로세스의 환경변수로 전달한다. cron에서 실행할 때도 같은 환경이 필요하다.

| 환경변수 | 설정 기준 |
|---|---|
| `ZBX_API_URL` | API 주소 전체를 지정한다. 예: `https://zabbix.example.org/zabbix/api_jsonrpc.php`. 사설 CA 인증서는 `CURL_CA_BUNDLE`로 지정할 수 있다. |
| `ZBX_API_TOKEN` | 설정하면 이 토큰으로 인증한다. 토큰 소유 계정에는 대상 사용자 조회와 배치가 호출하는 API 메서드의 실행 권한이 필요하다. |
| `ZBX_API_USER`, `ZBX_API_PASSWORD` | 토큰을 생략하면 로그인한다. 계정 기본값은 `Admin`이다. 암호를 생략하면 `/etc/zabbix/pgpw.enc`를 복호화한다. 키 파일은 `ZBX_KEY_FILE`로 지정하며 기본 경로는 `/etc/zabbix/.key`다. |
| `ZBX_INITIAL_PASSWORD` | 생성할 사용자에게 부여할 초기 비밀번호다. 실제 신규 생성 시 실행 환경의 비밀 설정에서 주입하고, 해당 Zabbix의 비밀번호 정책을 충족하는 값을 사용한다. |
| `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER` | PostgreSQL 접속 정보다. 스크립트 기본값은 기존 연동 환경 기준이며 포트는 `25441`, DB와 사용자는 `zabbix`다. 다른 환경에서는 호스트와 포트를 명시한다. |
| `PGPASSFILE`, `PGPASSWORD` | PostgreSQL 인증에 사용한다. 실행 계정의 `~/.pgpass`도 지원한다. 이 설정들이 없으면 기존 `/etc/zabbix/pgpw.enc` 파일이 있을 때 복호화한다. |
| `TIM_SCHEMA`, `ZBX_DB_SCHEMA` | 기본값은 각각 `imaonl`, `zabbix`다. Zabbix 테이블이 `public`에 있으면 `export ZBX_DB_SCHEMA=public`으로 지정한다. |
| `ZBX_ACTIVE_GROUP_ID`, `ZBX_DISABLED_GROUP_ID` | 기본값은 활성 `8`, 차단 `12`다. 배치는 그룹의 존재와 상태를 확인한다. 차단 그룹은 프런트엔드 접근 차단 또는 사용자 상태 비활성으로 설정되어 있어야 한다. |
| `ZBX_USER_ROLE_ID`, `ZBX_ADMIN_ROLE_ID`, `ZBX_SUPER_ROLE_ID` | TIM의 `user_auth` 값 `1`(사용자), `2`(관리자), `3`(슈퍼 관리자)에 대응한다. 기본 역할 ID는 각각 `1`, `2`, `3`이며, 생성 전에 API에서 역할 유형을 대조한다. |
| `PSQL_BIN` | `psql` 실행 파일 경로를 지정한다. 생략하면 `/prod/postgres/bin/psql`을 먼저 확인하고, 없으면 `PATH`에서 찾는다. |

DB 실행 계정은 해당 스키마에 접근할 수 있어야 한다. TIM 배치에는 `if_tim_user` 조회와 `complete_yn`, `user_grant_yn`, `mod_dt` 갱신 권한 및 Zabbix `users` 조회 권한이 필요하다. 미접속 배치는 Zabbix의 `users`, `auditlog`, `sessions`, `users_groups`를 조회한다.

## TIM 요청 처리 기준

`if_tim_user.user_id`를 Zabbix 로그인명인 `username`과 대조한다. 생성·삭제 요청을 먼저 처리하고, 그룹 변경 요청을 다시 조회한다. 생성·삭제가 미완료인 행은 그룹 변경 단계에서 제외한다.

| TIM 조건 | Zabbix 처리 | 성공 후 TIM 기록 |
|---|---|---|
| `complete_yn='N'`, `user_state='00'` | `user_name`을 이름으로 사용해 지정 역할과 활성 그룹으로 생성 | `complete_yn='Y'` |
| `complete_yn='N'`, `user_state='99'` | 해당 계정 삭제 | `complete_yn='Y'` |
| `user_grant_yn='Y'` | 기존 사용자를 차단 그룹으로 이동 | `user_grant_yn=NULL` |
| `user_grant_yn='N'` | 기존 사용자를 활성 그룹으로 이동 | `user_grant_yn=NULL` |

완료 처리 시 `mod_dt`도 갱신한다. 재실행 시 생성 요청의 로그인명·이름·역할·그룹이 기존 계정과 일치하거나, 삭제 요청의 계정이 DB와 API 양쪽에 이미 없으면 TIM 완료 처리만 한다. 기존 계정과 생성 요청이 충돌하면 해당 행을 실패로 남긴다.

## 60일 미접속 판정

다음 조건을 모두 만족하는 계정만 이동한다. 적용 직전에 해당 사용자 ID로 조건을 한 번 더 조회한다.

- 계정 생성 감사 기록(`resourcetype=0`, `action=0`)의 대상 ID가 현재 `userid`이고, 생성 시각이 60일 기준 시각보다 앞선다. 감사 기록 보관 기간이 지나 생성 기록이 삭제된 계정은 대상에서 빠진다.
- 기준 시각 이후 로그인 성공 감사 기록(`action=8`)과 세션 활동(`sessions.lastaccess`)이 모두 없다.
- `userid=1`인 계정과 이미 차단 그룹 하나에만 속한 계정은 제외한다.

## 로그와 재실행

처리 대상과 오류는 표준 오류로 출력한다. 파일로 남기려면 실행 명령 뒤에 `>> /경로/배치.log 2>&1`을 붙인다. 종료 코드 `0`은 정상 종료이며, 개별 요청이 실패하면 나머지 행을 처리한 뒤 0 이외의 값으로 종료한다. 같은 설치 경로에서 다른 배치가 실행 중이면 새 실행은 즉시 종료한다.

API 오류는 로그에 표시된 메서드와 오류 내용을 확인한다. API 반영과 TIM 완료 기록은 별도 단계다. 처리 도중 TIM 행이 바뀌면 완료 기록을 중단하므로, 최신 요청과 현재 Zabbix 상태를 확인한 후 다시 실행한다.
