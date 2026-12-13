# 에이전트 업그레이드 (Zabbix 7.0 모듈)

Zabbix 화면에서 리눅스 / 윈도우 / AIX 서버의 에이전트(5.x)를 7.0.26 으로 일괄 업그레이드한다.
메뉴: **관리 → 에이전트 업그레이드 → 현황판 / 일괄 업그레이드** (Super admin). dmove 모듈과 무관하게 혼자 동작한다.

설치, 사용법, 실패 원인 찾기, 설정값은 **설명서** `docs/산출물_에이전트업그레이드_설명서.docx` 에 있다. 여기는 코드를 고칠 사람용이다.

## 설치 요약

1. 이 폴더를 프론트엔드의 `modules/agentupgrade` 로 복사
2. `conf/agentupgrade.conf.php` 의 `patch_dir`, `patch_url` 채우기
3. `patch_dir` 과 `log_file` 의 폴더를 만들고 PHP 계정에 쓰기 권한
4. 관리 → 일반 → 모듈 → [디렉토리 스캔] → 사용

## 구조

| 파일 | 역할 |
|---|---|
| `conf/agentupgrade.conf.php` | 설정 |
| `scripts/` | 대상 서버에서 도는 스크립트. `install_*` 만 환경에 맞게 고치거나 추가한다 |
| `includes/Rules.php` | OS 판정, 조사 판정, 명령 만들기, 출력 판정. Zabbix 를 부르지 않는 순수 규칙 |
| `includes/Repository.php` | 전용 표와 대기열. DB 에 쓰는 유일한 곳 |
| `includes/UpgradeService.php` | 대상 조회, 원격 명령, 조사, 패치, 결과 확인, 작업자 |
| `includes/Scripts.php` | 고를 수 있는 설치 스크립트: Zabbix 에 등록된 것과 모듈의 것. 기본 스크립트 등록 |
| `includes/Uploads.php` | 패치 파일 올리기(나눠 받기, 검사), 지우기, 로그인 없이 열리는지 확인 |
| `includes/Log.php` | 웹 서버 로그 파일 |
| `actions/`, `views/` | 화면. 현황판(`UpgradeBoard`)은 일괄 업그레이드 화면과 같은 데이터와 JS 를 쓴다 |

## 동작

- 화면은 대기열(전용 표)에 넣고 상태를 읽기만 한다. 실행은 작업자(`UpgradeWork`)가 한다. 응답을 먼저 보내고 연결을 끊은 뒤
  대기열이 빌 때까지 웹 서버에서 돈다. 동시 작업자 수는 DB 이름 잠금으로 제한한다.
- 작업자가 죽으면(웹 서버 재시작 등) 다음에 화면을 열 때 이어진다. 패치 명령을 이미 보낸 서버는 다시 보내지 않고 결과만 확인한다.
- 원격 명령은 아이템 설정의 [테스트] 와 같은 `item.test` 요청으로 보낸다. 프록시와 암호화 설정은 호스트 설정을 따른다.
  요청한 사람의 로그인 세션을 쓰므로 로그아웃하면 멈춘다.
- 대상 서버의 패치 스크립트는 에이전트와 분리되어 돈다 (`systemd-run` → `setsid` → `nohup`, 윈도우는 SYSTEM 예약 작업).
- 패치 설정(파일, 받을 경로, 스크립트, 재기동 방법)도 전용 표에 남는다. 호스트별 kind=file, 묶음별 kind=group. 호스트별이 먼저다.
- 등록된 스크립트는 Zabbix 의 실행 기능을 쓰지 않고 내용만 가져와 설치 단계에서 돌린다. 재기동해도 끊기지 않게 하려는 것.
- 대상 서버의 `run/pid` 로 같은 서버에서 패치 두 개가 동시에 도는 것을 막는다.
- **새 버전으로 응답해야 성공**이다.

## 지켜야 할 것

- 코어 표의 구조를 바꾸지 않는다. 코어 데이터가 필요하면 API 로 넣는다. 지금은 [등록] 버튼이 `[디무브]` 로 시작하는 스크립트를 추가하는 것뿐이다.
- 전용 표는 `agent_upgrade` 하나. 화면을 처음 열 때 만들고, 권한이 없으면 `sql/` 을 직접 실행한다. 지우기: `DROP TABLE agent_upgrade;`
- sudo 는 쓰지 않는다. 가능 여부만 표시한다.
- 윈도우의 `survey_`, `check_url_`, `launch_`, `status_` 는 cmd 한 줄로 보낸다. 큰따옴표와 `%` 를 쓸 수 없고, 한 줄이 한 문장이어야 한다.
  `upgrade_`, `install_`, `restart_` 는 gzip+base64 로 보내므로 제한이 없다. 전체가 8,000자를 넘으면 안 된다. PowerShell 2 에서도 돌아야 한다.
- 유닉스 스크립트는 AIX 의 ksh88 에서도 돌아야 한다. 주석은 보내기 전에 뺀다.
- 올릴 수 있는 이름과 종류는 `Rules::uploadNameProblem` 이 정한다. 웹으로 열리는 폴더라서 느슨하게 하면 안 된다.

## 시험

`dev/agentupgrade/compose.yaml` 머리말 참고. 규칙 시험은 `dev/agentupgrade/tests/run.php`.
확인하지 못한 것: 실제 윈도우 서버와 AIX (흉내 낸 환경에서만 확인), RHEL 6/7 실물, 프록시 뒤 서버, PSK/인증서, MySQL, Apache mod_php.
