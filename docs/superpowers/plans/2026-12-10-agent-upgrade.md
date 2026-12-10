# 에이전트 업그레이드 화면 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Zabbix 5.0.2 모듈 `agentupgrade` — 호스트/그룹을 불러와 OS·버전별로 묶고, 묶음(또는 호스트)마다 고른 패치 파일로 에이전트를 7.0.26 으로 업그레이드하며, 오류를 보고 골라서 재시도한다.

**Architecture:** `v5_agentconf/agentconf` 와 같은 구조. Zabbix 를 쓰지 않는 순수 규칙 클래스 `UpgradeRules`(OS 판정, 묶음, 명령 생성, 출력 판정, 상태 접기)를 따로 두어 PHP CLI 로 시험한다. `AgentUpgradeService` 가 Zabbix API(호스트·아이템 조회, 전역 스크립트 생성/수정, 실행)를 맡는다. 브라우저 JS 가 호스트마다 `agentupgrade.exec` 를 한 단계씩 부르고 결과는 파일(`runs/<runid>/…`)에만 저장한다.

**Tech Stack:** PHP 7.2+ (5.0.2 웹 이미지의 PHP), Zabbix 5.0 모듈 API(manifest 1.0, `CController`, `API::*`, `CZabbixServer::executeScript`), 순수 JS(jQuery 는 5.0 프런트엔드에 있는 것만), Docker(시험).

**Spec:** `docs/superpowers/specs/2026-12-10-agent-upgrade-design.md`

## Global Constraints

- 대상 Zabbix 5.0.2, 모듈 `id: agentupgrade`, `namespace: AgentUpgrade`, Super admin 만 (`USER_TYPE_SUPER_ADMIN`). 메뉴: 관리 → 스크립트 바로 아래 "에이전트 업그레이드".
- DB 테이블 없음. 코어 파일 수정 없음. ZipArchive 등 기본 이미지에 없는 PHP 확장 금지.
- 목표 버전 기본값 `target_version` = `7.0.26`.
- 모듈이 만드는 전역 스크립트 이름 접두어: `[에이전트 업그레이드] ` (예: `[에이전트 업그레이드] linux - zabbix-agent-7.0.26.el7.rpm`, `[에이전트 업그레이드] 사전 확인 - linux`, `[에이전트 업그레이드] 버전 확인 - linux`).
- OS 판정 아이템 기본값: linux `system.run[/zabbix/script/OS_VERSION_LINUX.sh,]`, aix `system.run[/zabbix/script/OS_VER.sh]`, windows `system.uname`.
- 설치 명령은 설정 파일 `install[os][확장자]`. 기본값은 빈 문자열(주석 예시만). 비어 있으면 실패 유형 `설치 명령 없음`.
- 권한 없는 서버(root/Administrator 아님)는 `권한 없음`으로 표시하고 패치하지 않는다. sudo 시도 없음.
- RHEL 6/7 도 패치한다 (agentconf 의 재기동 제외 규칙 없음).
- 동시 실행 기본 3 (1~10), `max_pending` 5, `stop_after_fail` 2, 버전 확인 `delay` linux 60 / aix 60 / windows 60 초.
- 실패 유형 문자열(정확히): `설치 명령 없음`, `권한 없음`, `내려받기 명령 없음`, `내려받기 실패`, `원격 명령 꺼짐`, `에이전트 응답 없음`, `Zabbix 서버 응답 지연`, `버전 불일치`, `OS 모름`, `파일 선택 안 함`, `기타`.
- 모든 화면 문구와 주석은 한국어, agentconf 와 같은 말투.

## Review Focus

1. 스크립트 출력에 마커 줄이 하나도 없음(명령 틀 오타, Windows 따옴표 깨짐) → `기타`로 실패하고 출력 원문을 보여 준다. O 로 판정하면 안 된다.
2. 패치 단계에서 연결이 끊기거나 시간 초과 → X 가 아니라 `요청됨 (버전 확인 전)` 으로 두고 버전 확인으로 판정.
3. 이미 목표 버전인 호스트를 체크해 "전체"/"패치만" 실행 → 패치하지 않고 `이미 대상 버전`.
4. 묶음에서 다른 OS 파일(예: linux 묶음에 `.msi`)을 고름 → 경고 표시, 실행 시 그 호스트는 `파일 선택 안 함`이 아닌 경고 후 거부(`기타: OS 와 맞지 않는 파일`).
5. `patch_dir` 를 읽을 수 없음 → 화면에 안내를 띄우고 설정 파일 `files` 목록으로 계속 동작.

각 항목의 시험은 해당 Task 에 들어 있다 (1·2·3·4 → Task 2/3, 5 → Task 4).

---

## 파일 구조

```
v5_agentupgrade/
  README.md                         설치·사용·설정 설명 (agentconf README 형식)
  dev/compose.yaml                  5.0.2 시험 환경 (db, server, web, agent1 원격명령 켬, agent2 꺼짐)
  dev/patch/                        시험용 패치 파일 (가짜)
  tests/run.php                     순수 규칙 시험 실행기 (assert 모음, 실패 시 exit 1)
  tests/UpgradeRulesTest.php
  tests/StoreTest.php
  make_dist.py                      dist/agentupgrade_v1.0.zip 생성 (agentconf make_dist.py 본뜸)
  agentupgrade/
    manifest.json  Module.php
    conf/agentupgrade.conf.php
    lib/UpgradeRules.php            순수 규칙 (Zabbix 의존 없음)
    lib/Store.php                   파일 저장소 (agentconf Store 본뜸)
    lib/AgentUpgradeService.php     Zabbix API 연동
    actions/AgentUpgradeView.php    화면
    actions/AgentUpgradeLoad.php    대상 불러오기 → 실행(run) 만들기
    actions/AgentUpgradeSave.php    파일 선택 저장
    actions/AgentUpgradeExec.php    한 호스트 한 단계
    actions/AgentUpgradeDownload.php CSV
    views/agentupgrade.view.php  views/agentupgrade.json.php  views/js/agentupgrade.view.js.php
    data/.gitkeep  data/.htaccess
```

시험 실행 명령(모든 Task 공통):

```bash
docker run --rm -v "C:/zabbix/v5_agentupgrade:/m" --entrypoint php zabbix/zabbix-web-nginx-pgsql:ubuntu-5.0.2 /m/tests/run.php
```
통과 시 마지막 줄 `OK <n> assertions`, 실패 시 `FAIL …` 과 exit 1.

---

### Task 1: 뼈대, 설정 파일, OS·파일 규칙

**Files:**
- Create: `v5_agentupgrade/agentupgrade/{manifest.json,Module.php,conf/agentupgrade.conf.php,lib/UpgradeRules.php,data/.gitkeep,data/.htaccess}`, `v5_agentupgrade/tests/{run.php,UpgradeRulesTest.php}`, `v5_agentupgrade/.gitignore` (`agentupgrade/data/*` 단 `.gitkeep`,`.htaccess` 제외; `dist/`)

**Interfaces:**
- Produces (`namespace Modules\AgentUpgrade\Lib; final class UpgradeRules`, 모두 static):
  - `detectOs(array $values, array $conf): array` — `$values` = [아이템 키 => 마지막 값|null]. 반환 `['os' => 'linux'|'aix'|'windows'|'unknown', 'version' => string]`. `conf['os_items']` 순서(linux, aix, windows)대로 값이 비어 있지 않은 첫 키.
  - `groupOf(string $os, string $version, array $conf): string` — `conf['groups'][$os]` 의 `[정규식 => 묶음 이름]` 첫 일치. 없으면 `"$os (기타)"`, os 가 unknown 이면 `"OS 모름"`.
  - `fileOs(string $file, array $conf): ?string` — `conf['file_os']` (확장자 → os) 로 추정, 모르면 null.
  - `targetVersion(string $file, array $conf): string` — 파일 이름의 `/(\d+\.\d+\.\d+)/` 첫 일치, 없으면 `conf['target_version']`.
  - `listFiles(array $conf): array` — `['files' => [ ['name','url','os'] ...], 'warning' => ?string]`. `patch_dir` 를 scandir(숨김·폴더 제외), 실패하면 warning `'패치 폴더를 읽을 수 없습니다: <dir> (설정 파일 files 목록을 씁니다)'` 와 함께 `conf['files']`(키 → 파일명 또는 전체 URL) 사용. 둘 다 있으면 합친다(이름 중복은 폴더 쪽 우선). url = 값이 `http` 로 시작하면 그대로, 아니면 `rtrim(patch_url,'/').'/'.rawurlencode(name)`.

- [ ] **Step 1: 시험 실행기와 실패하는 시험 작성** — `tests/run.php`: `t_eq($got, $want, $msg)` / `t_true` 헬퍼, `tests/*Test.php` 를 require, 카운트 출력. `UpgradeRulesTest.php` 에 다음 단언:

```php
$conf = require __DIR__.'/../agentupgrade/conf/agentupgrade.conf.php';
t_eq(UpgradeRules::detectOs(['system.run[/zabbix/script/OS_VERSION_LINUX.sh,]' => 'Red Hat Enterprise Linux Server release 7.9 (Maipo)'], $conf),
     ['os' => 'linux', 'version' => 'Red Hat Enterprise Linux Server release 7.9 (Maipo)'], 'linux 판정');
t_eq(UpgradeRules::detectOs(['system.uname' => 'Windows WIN01 6.3.9600 Microsoft Windows Server 2012 R2 Standard x64'], $conf)['os'], 'windows', 'windows 판정');
t_eq(UpgradeRules::detectOs(['system.run[/zabbix/script/OS_VER.sh]' => '7100-05-03'], $conf)['os'], 'aix', 'aix 판정');
t_eq(UpgradeRules::detectOs(['system.uname' => ''], $conf)['os'], 'unknown', '값 없음 = 모름');
t_eq(UpgradeRules::groupOf('linux', 'Red Hat Enterprise Linux Server release 7.9 (Maipo)', $conf), 'RHEL 7', 'RHEL 7');
t_eq(UpgradeRules::groupOf('linux', 'CentOS release 6.10 (Final)', $conf), 'RHEL 6', 'CentOS 6 → RHEL 6');
t_eq(UpgradeRules::groupOf('linux', 'Rocky Linux release 8.8', $conf), 'RHEL 8', 'Rocky 8 → RHEL 8');
t_eq(UpgradeRules::groupOf('windows', 'Microsoft Windows Server 2012 R2', $conf), 'Windows 2012', 'Win 2012');
t_eq(UpgradeRules::groupOf('linux', 'SUSE 15', $conf), 'linux (기타)', '규칙 없음');
t_eq(UpgradeRules::groupOf('unknown', '', $conf), 'OS 모름', '모름');
t_eq(UpgradeRules::fileOs('zabbix-agent-7.0.26-release1.el7.x86_64.rpm', $conf), 'linux', 'rpm');
t_eq(UpgradeRules::fileOs('zabbix_agent-7.0.26-windows-amd64-openssl.msi', $conf), 'windows', 'msi');
t_eq(UpgradeRules::targetVersion('zabbix_agent-7.0.26-windows-amd64.msi', $conf), '7.0.26', '파일명 버전');
t_eq(UpgradeRules::targetVersion('agent_aix.tar.gz', $conf), '7.0.26', '기본 버전');
// listFiles: 임시 폴더에 a.rpm 생성 → 폴더 목록 + conf files 합치기, 없는 폴더 → warning
```

- [ ] **Step 2: 실행해 실패 확인** — 위 시험 명령. Expected: `Class 'Modules\AgentUpgrade\Lib\UpgradeRules' not found` 또는 FAIL.
- [ ] **Step 3: 설정 파일 작성** — `conf/agentupgrade.conf.php` 키: `data_dir`(''), `patch_dir`(''), `patch_url`(''), `files`([]), `target_version`('7.0.26'), `os_items`(위 3개 키, os 별), `groups` (linux: `/(red\s*hat|rhel|centos|rocky|oracle|alma)\D*(?<!\d)6/i => RHEL 6`, 7, 8, 9 동일 꼴; windows: `/2008/ => Windows 2008`, 2012, 2016, 2019, 2022; aix: `/^7\d00/ => AIX 7`, `/^6\d00/ => AIX 6`), `file_os` (`rpm,deb,tar.gz,tgz → linux`(tar 는 aix 와 겹치므로 `aix_tar_hint` 정규식 `/aix/i` 로 aix), `msi,zip → windows`, `bff,rte → aix`), `install` (os → 확장자 → '' + 주석 예시: `rpm -Uvh --replacepkgs {TMP}/{FILE}`, `msiexec /i "{TMP}\{FILE}" /qn /norestart`), `scripts`(Task 2), `concurrency` 3, `upgrade` (`delay`, `max_pending` 5, `stop_after_fail` 2), `perm_patterns`, `fail_patterns`(agentconf 값 복사), `version_item` `agent.version`, `search_limit` 20000. 모든 키에 한국어 주석.
- [ ] **Step 4: `UpgradeRules` 의 위 다섯 함수 구현**, `manifest.json`(actions: view/load/save/exec/download; view·load·save 는 `layout.htmlpage`/json 규칙을 agentconf 와 같게), `Module.php`(agentconf Module 그대로, 메뉴 이름 `에이전트 업그레이드`, action `agentupgrade.view`).
- [ ] **Step 5: 시험 통과 확인** — Expected: `OK <n> assertions`.
- [ ] **Step 6: Commit** — `git add v5_agentupgrade && git commit -m "에이전트 업그레이드: 모듈 뼈대, 설정 파일, OS/파일 규칙"`

### Task 2: 스크립트 명령 생성과 출력 판정

**Files:**
- Modify: `agentupgrade/lib/UpgradeRules.php`, `agentupgrade/conf/agentupgrade.conf.php` (`scripts` 항목)
- Test: `tests/UpgradeRulesTest.php`

**마커 약속 (스크립트 출력 ↔ 판정, 모든 OS 공통):** 한 줄에 `KEY=VALUE`.
- 사전 확인: `AU_USER=`, `AU_ROOT=1|0`, `AU_DL=curl|wget|perl|powershell|none`, `AU_TMP_OK=1|0`, `AU_AGENT_VERSION=`, `AU_CONF=<설정 파일 경로>`, `AU_CONF_LINE=<Server=/ServerActive=/AllowKey=/EnableRemoteCommands= 줄>`(여러 줄).
- 패치: 성공 시 `AU_SCHEDULED=1`, 실패 시 `AU_FAIL=NO_DL|DL_FAIL|SIZE0|NO_PERM|NO_TMP` + `AU_MSG=<원문>`.
- 버전 확인: `AU_AGENT_VERSION=<x.y.z>`.

**Interfaces:**
- Produces:
  - `scriptName(string $kind, string $os, string $file = ''): string` — kind `precheck` → `[에이전트 업그레이드] 사전 확인 - linux`, `verify` → `… 버전 확인 - linux`, `patch` → `[에이전트 업그레이드] linux - <file>` (Zabbix 이름 255자 제한: 넘으면 파일명 앞부분을 자르고 `~<md5 앞 8자>`).
  - `buildCommand(string $kind, string $os, array $file, array $conf): ?string` — `conf['scripts'][$os][$kind]` 틀의 `{URL} {FILE} {TMP} {DELAY} {INSTALL} {AGENT_BIN} {AGENT_CONF}` 치환. `{INSTALL}` 은 `install[$os][확장자]` 의 `{TMP}`,`{FILE}` 치환본. patch 인데 설치 명령이 비면 null.
  - `parseMarkers(string $out): array` — `['AU_ROOT' => '1', 'AU_CONF_LINE' => [..], ...]` (같은 키 여러 번이면 배열).
  - `judgePrecheck(string $out, array $conf): array` — `['ok'=>bool, 'fail'=>?string(실패 유형), 'reason'=>string, 'warnings'=>string[], 'agent_version'=>?string, 'conf_lines'=>string[]]`. 규칙: 마커 없음 → fail `기타`, reason `'사전 확인 출력 형식이 다름: '.요약(200자)`; `AU_ROOT=0` → `권한 없음`; `AU_DL=none` → `내려받기 명령 없음`; `AU_TMP_OK=0` → `권한 없음`. 경고: `AllowKey=system.run[*]` 줄 없음 → `'설정 확인 필요: AllowKey=system.run[*] 없음 (7.0 에이전트는 이 줄로 원격 명령을 켬)'`; `EnableRemoteCommands` 줄 있음 → `'설정 확인 필요: EnableRemoteCommands 줄이 있음 (7.0 에서 처리 확인 필요)'`.
  - `judgePatch(bool $exec_ok, string $out_or_err, array $conf): array` — `['state'=>'requested'|'fail'|'maybe', 'fail'=>?string, 'reason'=>string]`. `AU_SCHEDULED=1` 이고 `fail_patterns` 없음 → requested. `AU_FAIL=NO_DL` → `내려받기 명령 없음`, `DL_FAIL|SIZE0` → `내려받기 실패`, `NO_PERM|NO_TMP` → `권한 없음`. exec 실패이고 `isConnectionDrop` → maybe(`요청됨 (연결 끊김, 버전 확인 필요)`). 그 외 exec 실패 → `failType` 결과.
  - `judgeVerify(bool $exec_ok, string $out_or_err, string $target): array` — `['ok'=>bool, 'version'=>?string, 'fail'=>?string, 'reason'=>string]`. 버전 == target → ok. 다르면 `버전 불일치` (`'현재 7.0.10, 목표 7.0.26'`). exec 실패 → `에이전트 응답 없음` (`'패치 후 응답 없음, 에이전트가 내려갔을 수 있음'`).
  - `failType(string $text, array $conf): string` — agentconf `AgentConfService::failType` 이식(권한 패턴 → `권한 없음`, `Unsupported item key` → `원격 명령 꺼짐`, `Get value from agent failed|Cannot connect|Connection refused` → `에이전트 응답 없음`, `서버 응답 지연` → `Zabbix 서버 응답 지연`, 그 외 `기타`).
  - `isConnectionDrop(string $err): bool` — agentconf 의 같은 이름 함수 이식.

- [ ] **Step 1: 실패하는 시험 작성** — 단언:

```php
$pre_ok = "AU_USER=root\nAU_ROOT=1\nAU_DL=curl\nAU_TMP_OK=1\nAU_AGENT_VERSION=5.0.2\nAU_CONF=/etc/zabbix/zabbix_agentd.conf\nAU_CONF_LINE=Server=10.1.1.1\nAU_CONF_LINE=AllowKey=system.run[*]";
$r = UpgradeRules::judgePrecheck($pre_ok, $conf);
t_true($r['ok'] && $r['agent_version'] === '5.0.2' && $r['warnings'] === [], '사전 확인 정상');
t_eq(UpgradeRules::judgePrecheck(str_replace('AU_ROOT=1', 'AU_ROOT=0', $pre_ok), $conf)['fail'], '권한 없음', 'root 아님');
t_eq(UpgradeRules::judgePrecheck(str_replace('AU_DL=curl', 'AU_DL=none', $pre_ok), $conf)['fail'], '내려받기 명령 없음', '명령 없음');
t_eq(UpgradeRules::judgePrecheck("sh: syntax error", $conf)['fail'], '기타', '마커 없음 → 기타 (Review Focus 1)');
t_eq(count(UpgradeRules::judgePrecheck(str_replace("\nAU_CONF_LINE=AllowKey=system.run[*]", "\nAU_CONF_LINE=EnableRemoteCommands=1", $pre_ok), $conf)['warnings']), 2, '설정 경고 2개');
t_eq(UpgradeRules::judgePatch(true, "AU_SCHEDULED=1", $conf)['state'], 'requested', '예약됨');
t_eq(UpgradeRules::judgePatch(true, "AU_FAIL=DL_FAIL\nAU_MSG=curl: (22) 404", $conf)['fail'], '내려받기 실패', '404');
t_eq(UpgradeRules::judgePatch(true, "hello", $conf)['fail'], '기타', '마커 없음 패치 → 기타 (Review Focus 1)');
t_eq(UpgradeRules::judgePatch(false, 'Cannot read the response: connection reset', $conf)['state'], 'maybe', '연결 끊김 → 확인 필요 (Review Focus 2)');
t_eq(UpgradeRules::judgePatch(false, 'Unsupported item key.', $conf)['fail'], '원격 명령 꺼짐', '원격 명령 꺼짐');
t_true(UpgradeRules::judgeVerify(true, "AU_AGENT_VERSION=7.0.26", '7.0.26')['ok'], '버전 일치');
t_eq(UpgradeRules::judgeVerify(true, "AU_AGENT_VERSION=5.0.2", '7.0.26')['fail'], '버전 불일치', '불일치');
t_eq(UpgradeRules::judgeVerify(false, 'Get value from agent failed: cannot connect', '7.0.26')['fail'], '에이전트 응답 없음', '응답 없음');
t_eq(UpgradeRules::buildCommand('patch', 'linux', ['name' => 'a.rpm', 'url' => 'http://w/a.rpm'], $conf), null, '설치 명령 비면 null');
$c2 = $conf; $c2['install']['linux']['rpm'] = 'rpm -Uvh {TMP}/{FILE}';
t_true(strpos(UpgradeRules::buildCommand('patch', 'linux', ['name' => 'a.rpm', 'url' => 'http://w/a.rpm'], $c2), 'rpm -Uvh /tmp/zbx_upgrade/a.rpm') !== false, '설치 명령 치환');
t_true(strlen(UpgradeRules::scriptName('patch', 'linux', str_repeat('x', 400).'.rpm')) <= 255, '이름 255자');
```

- [ ] **Step 2: 실행해 실패 확인.**
- [ ] **Step 3: 설정 파일 `scripts` 작성** — os 별 `precheck` / `patch` / `verify` 틀과 `agent_bin`, `agent_conf`, `tmp` 기본값(linux·aix: `/usr/sbin/zabbix_agentd`, `/etc/zabbix/zabbix_agentd.conf`, `/tmp/zbx_upgrade`; windows: `C:\Program Files\Zabbix Agent\zabbix_agentd.exe`, `C:\Program Files\Zabbix Agent\zabbix_agentd.conf`, `C:\Windows\Temp\zbx_upgrade`). 틀은 위 마커를 출력해야 한다. linux/aix 패치 틀의 흐름: tmp 만들기 실패 → `AU_FAIL=NO_TMP`; curl → wget → perl(`LWP::Simple`) 순으로 받기, 셋 다 없으면 `AU_FAIL=NO_DL`; 받기 실패 → `AU_FAIL=DL_FAIL`; 크기 0 → `AU_FAIL=SIZE0`; 설치를 `{DELAY}`(기본 5)초 뒤로 예약(`systemd-run --on-active=` 있으면 그것, 없으면 `nohup sh -c 'sleep N; {INSTALL} > {TMP}/install.log 2>&1' >/dev/null 2>&1 &`) → `AU_SCHEDULED=1`. windows 는 `powershell -NoProfile -ExecutionPolicy Bypass -Command "…"` 한 줄: `Invoke-WebRequest` 로 받기, `schtasks /Create /SC ONCE /ST <지금+1분> /RU SYSTEM /TR "<INSTALL>"` 후 `/Run`, 관리자 확인은 `[Security.Principal.WindowsPrincipal]…IsInRole('Administrators')`. 3초 안에 끝나야 하므로 내려받기는 timeout 있는 명령으로(curl `-m`, wget `-T`) — 큰 파일이 3초를 넘을 수 있음을 README 에 적고 Task 7 에서 실제 시간 측정.
- [ ] **Step 4: 위 함수들 구현.**
- [ ] **Step 5: 시험 통과 확인.**
- [ ] **Step 6: Commit** — `"에이전트 업그레이드: 스크립트 명령 틀과 출력 판정"`

### Task 3: 저장소와 상태 접기

**Files:**
- Create: `agentupgrade/lib/Store.php`, `tests/StoreTest.php`
- Modify: `agentupgrade/lib/UpgradeRules.php`

**Interfaces:**
- Produces (`Store`, agentconf Store 를 본뜸, 엑셀 관련 제거):
  - `fromConfig(array $conf): Store`, `checkWritable(): ?string`, `isRunId($id): bool` (형식 `^\d{8}_\d{6}_[0-9a-f]{6}$`)
  - `createRun(array $targets, array $meta): string`, `hasRun`, `getMeta(string): array`, `saveMeta(string $runid, array $meta): void`, `getTargets(string): array`, `listRuns(int $limit = 50): array`
  - `appendResult(string $runid, array $rec): void` (results.jsonl 덧붙이기 + `agentupgrade.log` 한 줄), `getResults(string): array`, `getStates(string $runid): array` (키 → foldState 결과), `search(array $f, int $limit): array`
  - target 형식: `['key' => (string) hostid, 'hostid', 'host', 'name', 'os', 'os_version', 'group', 'agent_version_start' => ?string]`
  - meta 형식: `['created', 'user', 'groupids', 'hostids', 'group_files' => [묶음 => 파일명], 'host_files' => [key => 파일명]]`
  - rec 형식: `['time', 'key', 'host', 'os', 'group', 'step' => 'precheck'|'patch'|'verify', 'mode', 'scriptid', 'file', 'target_version', 'ok' => bool, 'state' => ?string, 'fail' => ?string, 'reason', 'warnings' => [], 'version' => ?string, 'output']`
- Produces (`UpgradeRules`):
  - `emptyState(): array` → `['pre' => '미실행', 'patch' => '미실행', 'verify' => '미실행', 'fail' => '', 'reason' => '', 'warnings' => [], 'version' => null, 'file' => '', 'requested_at' => null, 'last' => null]`
  - `foldState(?array $s, array $rec): array` — 기록을 시간 순으로 접는다. pre: `O`/`X`; patch: `요청됨 (버전 확인 전)` / `X` / `이미 대상 버전`; verify: `O`/`X`. 새 patch 요청이 오면 verify 를 `미실행`으로 되돌린다. fail/reason 은 마지막 실패 기록 것, 성공한 verify 가 오면 비운다.
  - `overall(array $s): string` — `O`(verify O) / `X`(어느 단계든 X) / `진행 중`(요청됨) / `미실행`.
  - `shouldPatch(array $s, string $target): array` — `[bool, ?string 사유]`. `$s['version'] === $target` 이면 `[false, '이미 대상 버전']` (Review Focus 3). patch 가 `요청됨` 이고 verify 미실행이면 `[false, '버전 확인 전']`.
  - `checkFileForOs(string $os, ?string $file_os): ?string` — 다르면 `'OS 와 맞지 않는 파일 (<file_os> 파일, 호스트 <os>)'` (Review Focus 4).

- [ ] **Step 1: 실패하는 시험 작성** — 임시 폴더로 Store 만들어 createRun → appendResult 3건(precheck O, patch requested, verify O 7.0.26) → `getStates` 가 `overall` `O`, version `7.0.26`; 이어서 `shouldPatch` 가 `[false, '이미 대상 버전']`; patch X 기록 후 `fail` 이 그 실패 유형; 다시 patch requested 하면 verify `미실행`; `checkFileForOs('linux', 'windows')` 가 문자열, `('linux','linux')` 가 null; `isRunId('../x')` false.
- [ ] **Step 2: 실패 확인. Step 3: 구현. Step 4: 통과 확인.**
- [ ] **Step 5: Commit** — `"에이전트 업그레이드: 파일 저장소와 상태 접기"`

### Task 4: Zabbix 연동 서비스와 액션

**Files:**
- Create: `agentupgrade/lib/AgentUpgradeService.php`, `actions/{AgentUpgradeLoad,AgentUpgradeSave,AgentUpgradeExec,AgentUpgradeDownload}.php`, `views/agentupgrade.json.php`(agentconf 것 그대로)
- Create: `v5_agentupgrade/dev/compose.yaml`, `dev/patch/zabbix-agent-7.0.26-test.tar.gz`(작은 가짜 파일), `dev/bootstrap.sh`(API 로 agent1/agent2 호스트, linux OS 아이템 등록)

**Interfaces:**
- Consumes: Task 1–3 전부.
- Produces (`AgentUpgradeService`, static):
  - `loadConfig(): array` (agentconf 와 같이 conf 파일 + 누락 키 기본값)
  - `loadTargets(array $groupids, array $hostids, array $conf): array` — `API::Host()->get(['output'=>['hostid','host','name','status'], 'groupids'|'hostids', 'filter'=>['status'=>HOST_STATUS_MONITORED]])` 합집합, 아이템 `API::Item()->get(['output'=>['hostid','key_','lastvalue'], 'hostids', 'filter'=>['key_'=>[os_items…, version_item]]])` → `detectOs`, `groupOf` → Task 3 target 형식.
  - `ensureScript(string $kind, string $os, array $file, array $conf): array` — `[scriptid|null, ?error]`. `API::Script()->get(['filter'=>['name'=>…]])`; 없으면 `create(['name','command','type'=>ZBX_SCRIPT_TYPE_CUSTOM_SCRIPT,'execute_on'=>ZBX_SCRIPT_EXECUTE_ON_AGENT,'host_access'=>PERM_READ_WRITE,'usrgrpid'=>0,'groupid'=>0])`, 명령이 다르면 `update`. 명령이 null 이면 `[null, '설치 명령 없음']`.
  - `execute(int $scriptid, int $hostid): array` — agentconf `AgentConfService::execute` 그대로.
  - `agentVersionItem(int $hostid, array $conf): ?string` — `agent.version` 마지막 값 (버전 확인 실패 시 보조).
- Produces (액션, 입력 → JSON):
  - `agentupgrade.load` POST `groupids[]`, `hostids[]` → `createRun` → `{runid, targets, groups:[{group, os, count, versions:{ver:n}}], files, files_warning}`
  - `agentupgrade.save` POST `runid`, `group_files` (JSON 문자열), `host_files` (JSON 문자열) → `saveMeta` → `{ok:true}`
  - `agentupgrade.exec` POST `runid`, `key`, `mode` ∈ `all,precheck,patch,verify` (`all` 의 첫 요청은 precheck+patch 를 한 번에, verify 는 JS 가 delay 뒤 따로) → 기록하고 `{state, rec, wait?}`. 파일은 `host_files[key] ?? group_files[group]`; 없으면 `파일 선택 안 함`; `checkFileForOs` 실패면 `기타`; `shouldPatch` 거부면 기록(`이미 대상 버전`)만. verify 는 `requested_at + delay` 전이면 기록 없이 `{wait: 남은초}`. verify 실행 실패 시 `agentVersionItem` 으로 한 번 더 보고, 그 값이 목표와 같고 `requested_at` 뒤의 값이면 O (reason `'원격 명령 실패, agent.version 아이템으로 확인'`).
  - `agentupgrade.download` GET `runid` → CSV (UTF-8 BOM): 호스트, 이름, OS, OS 버전, 묶음, 파일, 시작 버전, 현재 버전, 사전 확인, 패치, 버전 확인, 종합, 실패 유형, 사유, 경고, 마지막 실행.
  - 모든 액션 `checkPermissions` = Super admin, 입력 검증 실패 시 `{error:'입력값 오류'}`, runid 는 `isRunId` 로 검사.

- [ ] **Step 1: 시험 환경 올리기** — `dev/compose.yaml`: agentconf compose 를 복사해 프로젝트 이름 `zbx50agentupgrade`, 포트 `127.0.0.1:18960`, 웹에 `../agentupgrade:/usr/share/zabbix/modules/agentupgrade` 와 `./patch:/usr/share/zabbix/agentpatch:ro` 를 붙임(nginx 가 `/agentpatch/` 를 정적 파일로 줌을 확인). agent1 은 `/zabbix/script/OS_VERSION_LINUX.sh` 를 만들어 `Red Hat Enterprise Linux Server release 7.9 (Maipo)` 를 출력. `docker compose -f v5_agentupgrade/dev/compose.yaml up -d` 후 `bash v5_agentupgrade/dev/bootstrap.sh` (API: Admin/zabbix 로그인, 호스트 2개 + OS 아이템 + `agent.version` 아이템). 모듈을 관리 → 일반 → 모듈에서 켬(bootstrap 이 `module` 표 대신 화면 절차를 README 대로 수행해도 됨).
- [ ] **Step 2: 시험 전용 설정** — `conf` 에 `patch_dir` = `/usr/share/zabbix/agentpatch`, `patch_url` = `http://web:8080/agentpatch`, `install.linux['tar.gz']` = `tar -xzf {TMP}/{FILE} -C {TMP} && touch {TMP}/installed` 는 **dev 전용 설정 파일**(`dev/agentupgrade.conf.dev.php`, compose 에서 conf 위에 마운트)로 둔다. 운영 conf 기본값은 비운 채 유지.
- [ ] **Step 3: 서비스와 액션 구현.**
- [ ] **Step 4: 통합 확인 (curl 로 액션 호출, 세션 쿠키 사용)** — load(agent1, agent2) → agent1 os `linux`, group `RHEL 7`; agent2 는 OS 아이템 없음 → `OS 모름`. agent1 exec `precheck` → `pre O`(root), 관리 → 스크립트에 `[에이전트 업그레이드] 사전 확인 - linux` 생김. agent2 exec → `원격 명령 꺼짐`. agent1 exec `patch` → `요청됨`, 5초 뒤 컨테이너에 `/tmp/zbx_upgrade/installed` 존재(`docker compose exec agent1 ls /tmp/zbx_upgrade`). verify → 버전 5.0.2 → `버전 불일치` (가짜 설치이므로 정상). patch_dir 를 일시적으로 없는 경로로 바꾸면 load 의 `files_warning` 이 채워지고 `files` 는 conf `files` 로 나옴 (Review Focus 5). `Store`/규칙 시험도 다시 통과.
- [ ] **Step 5: Commit** — `"에이전트 업그레이드: Zabbix 연동, 액션, 5.0.2 시험 환경"`

### Task 5: 화면 (보기와 파일 선택)

**Files:**
- Create: `actions/AgentUpgradeView.php`, `views/agentupgrade.view.php`, `views/js/agentupgrade.view.js.php`

**Interfaces:**
- Consumes: Task 4 액션 JSON.
- View 데이터: `conf` 요약(목표 버전, 동시 실행, delay, max_pending, stop_after_fail), `files`, `files_warning`, `runs`(listRuns), `store_error`(checkWritable), 열린 `runid`(GET `runid` 있으면 targets/meta/states).

화면 구역 (spec 의 텍스트 스케치 그대로):
1. **대상 불러오기** — `CMultiSelect` 호스트 그룹(`hostgroups`), 호스트(`hosts`), [불러오기]; 이전 실행 드롭다운(runid, 시각, 대상 수) [열기].
2. **OS·버전별 패치 파일** — 묶음 표(묶음, 호스트 수, 현재 에이전트 버전 분포, 파일 select). 파일 select 옵션 뒤에 OS 표시, 묶음 OS 와 다르면 줄에 경고 글자. 바꾸면 `agentupgrade.save`. 목표 버전 표시. `files_warning` 있으면 위에 안내 상자.
3. **대상 목록** — 칸: ☐, 호스트, OS, OS 버전, 묶음, 시작 버전, 현재 버전, 패치 파일(select, 개별이면 `(개별)`), 사전 확인, 패치, 버전 확인, 종합, 실패 유형, 사유(짧게, 누르면 펼침: 단계별 기록 + 출력 `<pre>`), 경고, 마지막 실행, [이 호스트만]. 필터: 이름/호스트, OS, 묶음, 종합, 실패 유형, 실패만, 권한 실패만. 체크: 한 칸 / Shift+클릭 범위 / 보이는 것 모두 체크·해제 (agentconf JS 의 같은 기능 이식). **실패 유형별 건수** 막대(누르면 그 유형 필터).
4. **결과 조회** — agentconf 하단과 같음 (호스트별 현재 상태 / 단계별 기록, 기간, CSV).

- [ ] **Step 1: 화면과 JS 의 보기 부분 구현** (실행 루프는 Task 6).
- [ ] **Step 2: 확인** — 브라우저(http://127.0.0.1:18960)로 그룹 불러오기 → 묶음 `RHEL 7` 1건, `OS 모름` 1건; 파일 고르고 새로고침 후 이전 실행 열기 → 고른 파일 유지; 개별 파일 지정 후 `(개별)` 표시; 실패 유형 막대 클릭 필터 동작. 스크린샷을 남긴다.
- [ ] **Step 3: Commit** — `"에이전트 업그레이드: 화면 (대상 불러오기, 묶음별 파일 선택, 목록, 조회)"`

### Task 6: 실행 루프, 안전장치, 재시도

**Files:**
- Modify: `views/js/agentupgrade.view.js.php`, `views/agentupgrade.view.php`

**동작 (spec "실행 단계", "안전장치", "오류 보기와 선택해서 재시도"):**
- 실행 작업: `전체` / `사전 확인만` / `패치만` / `버전 확인만`. 실행 대상: `체크한 호스트` / `보이는 호스트 전체`. [실행] [중지].
- 동시 실행 수만큼 병렬로 `agentupgrade.exec`. `전체` 는 exec(`all`) → 결과가 `요청됨`/`maybe` 이면 대기열에 넣고 delay 뒤 exec(`verify`). 서버가 `{wait}` 를 주면 그만큼 뒤 다시 부름.
- 버전 확인 전인 호스트가 `max_pending` 이면 새 패치를 시작하지 않고 기다린다.
- 패치 실패(패치 X 또는 verify `에이전트 응답 없음`)가 `stop_after_fail` 번 연속이면 남은 패치를 멈추고 상단에 `연속 실패로 자동 중지` 표시. 대기 중인 verify 는 끝까지 한다.
- 중지 버튼: 새 요청을 멈추고 진행 중 요청과 대기 중 verify 는 끝낸다.
- 실행 중 줄마다 즉시 갱신, 실패 유형 막대 갱신.
- 재시도: 필터(예: `실패만`, 실패 유형 막대) → 보이는 것 모두 체크 → 작업 고르고 실행. 파일을 바꿨으면 바뀐 파일로. O 인 호스트는 서버가 `이미 대상 버전` 으로 거른다.
- 창을 닫으면 대기 중 verify 는 실행되지 않음 → 화면 상단 안내 문구(agentconf 와 같은 문장 형식).

- [ ] **Step 1: 구현.**
- [ ] **Step 2: 확인 (시험 환경)** — agent1·agent2 체크 후 `전체`: agent2 `원격 명령 꺼짐`, agent1 사전 확인 O → 패치 요청됨 → delay 뒤 버전 확인 `버전 불일치`(가짜 설치). 연속 실패 시험: 설정에서 `stop_after_fail`=1 로 두고 두 호스트 실행 → 첫 실패 뒤 자동 중지 표시. `실패만` 필터 → 체크 → `사전 확인만` 재실행 → 기록이 이어 쓰이고(results.jsonl 줄 수 증가) 목록은 마지막 상태. CSV 내려받아 칸 확인.
- [ ] **Step 3: Commit** — `"에이전트 업그레이드: 실행, 자동 중지, 선택 재시도"`

### Task 7: 7.0.26 에이전트 실확인, README, 배포본

**Files:**
- Create: `v5_agentupgrade/README.md`, `v5_agentupgrade/make_dist.py`
- Modify: `dev/compose.yaml` (agent3: `zabbix/zabbix-agent:ubuntu-7.0.26` 또는 사용 가능한 7.0 에이전트 이미지 — 없으면 pull)

- [ ] **Step 1: 7.0.26 에이전트 실확인** — agent3 을 5.0.2 서버에 붙여 (a) 패시브 아이템(`agent.version`, `system.uname`)이 들어오는지, (b) `AllowKey=system.run[*]` 로 전역 스크립트가 실행되는지, (c) 설정 파일에 `EnableRemoteCommands=1` 이 있을 때 에이전트가 뜨는지/무시하는지 `docker compose logs agent3` 로 확인. 결과를 README "운영 전 확인" 에 그대로 적는다. (c) 가 기동 실패면 설계 문서의 경고 문구를 `오류: EnableRemoteCommands 줄을 지워야 7.0 에이전트가 뜸` 으로 바꾸고 `judgePrecheck` 시험도 고친다.
- [ ] **Step 2: 내려받기 시간 측정** — 실제 크기(약 10MB) 가짜 파일로 agent1 패치 → 3초(서버 Timeout) 안에 끝나는지. 넘으면 README 에 "서버 `Timeout` 을 30 으로" 또는 "내려받기도 백그라운드로" 중 택하도록 적고, 패치 틀을 내려받기까지 백그라운드로 옮기는 변형(`AU_SCHEDULED=1` 을 먼저 출력)을 conf 주석 예시로 추가.
- [ ] **Step 3: README** — agentconf README 형식: 화면 구성 표, 판정 규칙, 실패 유형, 안전장치, 재시도, 설정 파일 키 설명(특히 `patch_dir`/`patch_url`/`files`/`install`), 설치(모듈 복사 → data_dir → 모듈 켜기), 운영 전 확인(원격 명령, Timeout, 웹 서버 HTTP 접근, root, 5.0 서버 + 7.0 에이전트 결과), 저장 파일, 로컬 시험.
- [ ] **Step 4: 배포본** — `make_dist.py` (agentconf 본뜸, `data/` 내용 제외) → `python v5_agentupgrade/make_dist.py` → `dist/agentupgrade_v1.0.zip` 생성, 압축 목록에 `agentupgrade/manifest.json` 포함 확인.
- [ ] **Step 5: 전체 시험 재실행** (규칙 시험 OK, 시험 환경에서 Task 6 Step 2 한 번 더).
- [ ] **Step 6: Commit** — `"에이전트 업그레이드: 7.0.26 에이전트 확인 결과, README, 배포본"`
