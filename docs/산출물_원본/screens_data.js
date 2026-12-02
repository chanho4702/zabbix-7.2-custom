// 화면별 구현 내용 (build.js 가 읽는다). 경로는 ui/modules/dmove/ 기준.
module.exports = [
	{
		title: 'SW 인벤토리',
		info: [
			['메뉴', '인벤토리 > SW 인벤토리'],
			['액션', '`swinventory.list` (화면), `swinventory.export` (CSV), `swinventory.agent` (Agent 상태 입력 창), `swinventory.agent.save` (저장)'],
			['기능', 'ITSM 서버 목록을 기준으로 서버마다 Zabbix 등록(Agent 설치) 여부와 OS / WEB / WAS / DB / 이중화 솔루션을 한 표로 보여 준다. Zabbix 에 등록되지 않은 서버는 담당자가 Agent "미설치 / 예외" 상태와 사유를 입력한다.'],
			['권한', '"인벤토리 > 호스트" 화면 권한이 있는 역할 (게스트 제외)'],
			['내보내기', 'CSV (필터가 적용된 전체 행, 파일명 `sw_inventory_YYYYmmdd_HHMMSS.csv`)']
		],
		files: [
			['`actions/inventory/swinventory/SwInventoryList.php`', '필터 저장/읽기, 행 생성·필터·정렬 호출, 화면 페이징 또는 내보내기'],
			['`actions/inventory/swinventory/AgentEdit.php`', 'Agent 상태 입력 창 데이터 (현재 상태, 최근 기록 5건)'],
			['`actions/inventory/swinventory/AgentSave.php`', '상태·사유 저장 (입력 검사 후 상태 표에 한 줄 추가)'],
			['`includes/SwInventoryService.php`', 'Zabbix 호스트 조회, ITSM 매칭, Agent 상태 적용, 필터, 정렬'],
			['`includes/SoftwareResolver.php`', 'OS / WEB / WAS / DB / 이중화 값 결정 (인벤토리 필드 대응)'],
			['`includes/AgentStatusRepository.php`', 'Agent 상태 표(`extends_agent`) 존재 확인, 자동 생성, 조회, 저장'],
			['`includes/ItsmRepository.php`', 'ITSM 서버 목록 조회'],
			['`views/inventory/swinventory.list.php`', '필터, 표, 안내 상자'],
			['`views/inventory/swinventory.agent.php`', 'Agent 상태 입력 창 (상태 선택, 사유, 최근 기록 표)'],
			['`views/js/inventory/swinventory.list.js.php`', 'Agent 링크 클릭 → 입력 창 열기, 저장 후 화면 새로 고침']
		],
		flow: [
			'필터 값(ITSM 명, OS, WEB, WAS, DB, 이중화, Agent 상태, 호스트 그룹/호스트)을 사용자 프로파일에 저장하고 읽는다.',
			'Zabbix 호스트와 인벤토리 필드를 DB 에서 읽는다 (템플릿 제외, 그룹/호스트 필터 적용).',
			'`host.get` 으로 사용자가 볼 수 있는 호스트를 구해 호스트 인벤토리 링크 표시에 쓴다.',
			'ITSM 서버 목록을 읽는다. ITSM 한 줄이 화면 한 줄이며, `ci_name` 과 Zabbix 호스트명(`host`)이 대소문자 무시로 같으면 매칭한다.',
			'매칭된 서버는 "설치", 매칭되지 않은 서버는 Agent 상태 표의 최신 기록(2 미설치, 4 예외, 기록 없음 = 미설치)으로 상태를 정한다.',
			'IP / Description 은 ITSM 값, OS / WEB / WAS / DB / 이중화는 Zabbix 호스트 인벤토리 값을 쓴다.',
			'필터(부분 일치, AND)와 정렬을 적용해 화면은 페이지로 나누고, 내보내기는 전체 행을 CSV 로 보낸다.',
			'Agent 상태 입력: 미설치/예외와 사유를 받아 `itsm_<ITSM id>` 키로 상태 표에 한 줄 추가한다 (이력 누적, 최신 기록이 현재 상태).'
		],
		api: [
			['`host.get`', '`output [hostid]`, `preservekeys`', '사용자가 볼 수 있는 호스트 (호스트 인벤토리 링크 표시 여부)'],
			['`hostgroup.get`, `host.get`', '`output [groupid, name]` / `[hostid, name]`', '필터 선택 칸 표시']
		],
		sql: [
			['`hosts` + `host_inventory` (LEFT JOIN), `hosts_groups`', '`hostid, host, name, description, inventory_mode, os, software_app_a~d`\n조건: `status IN (0,1)`, `flags IN (0,4)`, 그룹/호스트 필터', 'ITSM 과 매칭할 Zabbix 호스트와 인벤토리 값'],
			['ITSM 표 (`itsm.conf.php`)', '`SELECT id, ci_name, ip_address, description`', '화면 행의 기준 목록, IP, Description'],
			['`extends_agent` (`swinventory.conf.php`)', '키별 최신 기록: `hostid IN (...)` 이고 `(hostid, clock)` 이 키별 `MAX(clock)` 인 줄\n입력 창: 해당 키의 최근 5건 (`ORDER BY clock DESC`)', 'Agent 미설치 / 예외 상태와 사유'],
			['`extends_agent`', '`INSERT (hostid, agent, explanation, clock, userid, username, useralias)`', 'Agent 상태 저장'],
			['`information_schema.tables`', '표 존재 확인. 상태 표가 없으면 `CREATE TABLE` + 색인 `(hostid, clock)` 자동 생성', 'ITSM 표, 상태 표 확인']
		],
		items: [
			['인벤토리 `os`', 'OS 열'],
			['인벤토리 `software_app_a`', 'WEB 열'],
			['인벤토리 `software_app_b`', 'WAS 열'],
			['인벤토리 `software_app_c`', 'DB 열'],
			['인벤토리 `software_app_d`', '이중화 솔루션 열']
		],
		itemsHead: ['사용 데이터', '용도'],
		columns: '호스트, 표시명, IP, Description, OS, WEB, WAS, DB, 이중화 솔루션, Agent 설치 (모든 열 정렬 가능. Agent: 설치 초록 / 미설치 빨강 / 예외 회색, 미등록 서버는 링크로 입력)',
		profile: '`web.dmove.swinventory.*` (필터, 정렬)',
		conf: ['`conf/itsm.conf.php`', '`conf/swinventory.conf.php`']
	},
	{
		title: '서버 시간 확인',
		info: [
			['메뉴', '보고서 > 서버 시간 확인'],
			['액션', '`uptime.list`'],
			['기능', '서버별 가동 시간(`system.uptime`)으로 서버 현재 가동 시간과 기동 시각을 보여 준다. "N day 이상" 필터로 오래 재기동하지 않은 서버를 찾는다.'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 호스트만'],
			['내보내기', '없음']
		],
		files: [
			['`actions/reports/uptime/UptimeList.php`', '필터, 호스트/아이템 조회, 가동 시간 계산, 정렬, 페이징'],
			['`views/reports/uptime.list.php`', '필터(그룹/호스트, OS/Version, 서버 Uptime N day 이상)와 표. 호스트명에 Zabbix 호스트 메뉴']
		],
		flow: [
			'필터 값을 프로파일에 저장하고 읽는다.',
			'`host.get` 으로 필터에 맞는 호스트(모니터링 중인 아이템이 있는 호스트, 인벤토리 OS 검색)를 구한다.',
			'`item.get` 으로 그 호스트들의 `system.uptime` 활성 아이템의 최근 값을 한 번에 읽는다.',
			'가동 일수 = `가동 초 ÷ 86400` (정수). "N day 이상" 필터에 맞지 않는 서버를 뺀다.',
			'서버 Time = "N 일, HH:MM:SS", 서버 start = 최근 수집 시각 − 가동 초.',
			'Description 은 ITSM 설명, 없으면 Zabbix 호스트 설명을 쓴다. 정렬 후 페이지로 나눈다.'
		],
		api: [
			['`host.get`', '`output [hostid, name, description]`, `with_monitored_items`, `searchInventory {os}`, `selectInventory [os]`, `selectInterfaces [type, useip, ip, dns]`, 그룹/호스트 조건', '대상 호스트, OS, IP'],
			['`item.get`', '`output [itemid, hostid, lastvalue, lastclock]`, `filter {key_: system.uptime, status: 활성}`', '가동 초(`lastvalue`)와 수집 시각(`lastclock`)'],
			['`hostgroup.get`, `host.get`', '이름 조회', '필터 선택 칸 표시']
		],
		sql: [
			['ITSM 표', '`SELECT id, ci_name, ip_address, description`', 'Description']
		],
		items: [
			['`system.uptime`', '정확히 일치, 활성 아이템', '코드 상수 (`UptimeList::UPTIME_ITEM_KEY`)'],
			['인벤토리 `os`', '부분 일치 검색', 'OS 열, OS/Version 필터']
		],
		itemsHead: ['아이템 키 / 데이터', '일치 방식', '정의 위치'],
		columns: '호스트(정렬), IP, Description, OS, 서버 Time(정렬), 서버 start. IP 는 Agent → SNMP → JMX → IPMI 인터페이스 순서로 첫 값',
		profile: '`web.dmove.uptime.*` (필터, 정렬)',
		conf: ['`conf/itsm.conf.php` (Description)']
	},
	{
		title: '저사용 / 고사용 서버 사용현황',
		info: [
			['메뉴', '보고서 > 저사용 서버 사용현황, 보고서 > 고사용 서버 사용현황'],
			['액션', '`lowserver.list`, `lowserver.export`, `highserver.list`, `highserver.export`, `serverusage.threshold` ([기준설정] 창), `serverusage.threshold.save`'],
			['기능', '기간 동안 CPU 평균 사용률과 Peak 가 기준에 맞는 서버를 찾는다. 시간대는 업무시간 / 업무외시간 / 전체 중 선택. [기준설정] 으로 사용자마다 기준값을 바꾼다.'],
			['판정', '저사용: 평균 ≤ 30% 그리고 Peak ≤ 70%\n고사용: 평균 ≥ 50% 그리고 Peak ≥ 70%  (기준값은 [기준설정] 값, 없으면 conf 기본값)'],
			['계산', '일평균 = 그날 시간별 평균(`value_avg`)의 평균, 일 Peak = 그날 시간별 최대(`value_max`)의 최대\n기간 평균 = 일평균의 평균, 기간 Peak = 일 Peak 의 최대 (소수 둘째 자리 반올림)\n한 호스트에 CPU 아이템이 여럿이면 기간 평균이 큰 아이템을 쓴다.'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 활성 호스트만'],
			['내보내기', 'CSV (`lowserver_*.csv`, `highserver_*.csv`. 평균/Peak 는 숫자)']
		],
		files: [
			['`actions/reports/serverusage/ServerUsageController.php`', '두 화면 공통 처리: 기간 검사, 호스트 조회, 집계 호출, Description, 정렬, 내보내기'],
			['`actions/reports/lowserver/LowServerList.php`', '저사용: 제목, 기준 안내문, 판정식'],
			['`actions/reports/highserver/HighServerList.php`', '고사용: 제목, 기준 안내문, 판정식'],
			['`actions/reports/serverusage/ThresholdEdit.php`, `ThresholdSave.php`', '[기준설정] 창 열기 / 저장 (1~99, CSRF 검사)'],
			['`includes/ServerUsageService.php`', 'CPU 아이템 찾기, `trends` / `trends_uint` 집계, 보관 기간 확인'],
			['`includes/ServerUsageThresholds.php`', '사용자별 기준값 읽기/저장 (프로파일)'],
			['`includes/UsageCache.php`', '집계 결과 파일 캐시 (기본 300초)'],
			['`views/reports/serverusage.list.php`', '필터(그룹/호스트, 시작/종료일, 시간대), [CSV 내보내기] [기준설정] 버튼, 기준 안내문, 표'],
			['`views/reports/serverusage.threshold.php`', '[기준설정] 창 (기준값 4개)'],
			['`views/js/reports/serverusage.list.js.php`', '[기준설정] 창 열기, 저장 후 새로 고침']
		],
		flow: [
			'필터 값을 저장하고 읽는다. 기간 기본값은 지난달 1일 ~ 말일 (시작일 00:00:00 ~ 종료일 23:59:59).',
			'기간을 검사한다: 날짜 형식, 시작일 ≤ 종료일, 최대 `max_period_days`(366일).',
			'`host.get` 으로 사용자가 볼 수 있는 활성 호스트를 구한다.',
			'`item.get` 으로 그 호스트들의 CPU 사용률 아이템을 찾는다 (정확히 일치 키 + 앞부분 일치 키).',
			'`trends` 와 `trends_uint` 를 한 번의 SQL 로 집계해 아이템별 기간 평균과 Peak 를 구한다 (사용자 시간대 자정 기준 일 단위). 같은 조건이면 캐시를 쓴다.',
			'판정식에 맞는 호스트만 남기고 ITSM Description 을 붙인다.',
			'선택한 시작일이 트렌드 보관 기간보다 이르면 경고를 띄운다.',
			'정렬 후 화면은 페이지로 나누고, 내보내기는 전체 행을 CSV 로 보낸다.'
		],
		api: [
			['`host.get`', '`output [hostid, host, name, description]`, `filter {status: 모니터링}`, `selectInterfaces [ip, main, type]`, 그룹(하위 포함)/호스트 조건', '집계 대상 호스트, 이름, IP'],
			['`item.get` (정확히 일치)', '`output [itemid, hostid, trends]`, `filter {key_: exact 키 목록}`', 'CPU 사용률 아이템, 트렌드 보관 기간'],
			['`item.get` (앞부분 일치)', '`output [itemid, hostid, trends]`, `search {key_: prefix 목록}`, `startSearch`, `searchByAny`', '〃'],
			['`hostgroup.get`, `host.get`', '이름 조회', '필터 선택 칸 표시']
		],
		sql: [
			['`trends`, `trends_uint` (UNION ALL)', '`itemid, clock, value_avg, value_max`, `clock` 기간 조건\n일별 `AVG(업무시간 조건의 value_avg)`, `MAX(value_max)` → 아이템별 `AVG(일평균)`, `MAX(일 Peak)`\n업무시간: 시각 9~18시 미만 + 월~금, 업무외: 그 밖의 시각', '기간 평균, Peak'],
			['ITSM 표', '`SELECT id, ci_name, ip_address, description`', 'Description (호스트 표시명 대소문자 무시 일치)']
		],
		items: [
			['`100-system.cpu.util[all,idle,avg1]`', '정확히 일치', '`serverusage.conf.php` `cpu_item_keys.exact` (리눅스)'],
			['`system.cpu.util`', '정확히 일치', '〃 (윈도우)'],
			['`system.run[cat /zabbix/script/res_vmstat.log|awk`', '앞부분 일치', '`cpu_item_keys.prefix` (유닉스)']
		],
		itemsHead: ['아이템 키', '일치 방식', '정의 위치'],
		columns: '호스트(정렬), IP, Description, 평균CPU사용률(%)(정렬), Peak(%)',
		profile: '`web.dmove.lowserver.*`, `web.dmove.highserver.*` (필터, 정렬), 기준값 `web.report.server.cpulow`, `peaklow`, `cpuhigh`, `peakhigh`',
		conf: ['`conf/serverusage.conf.php`', '`conf/itsm.conf.php` (Description)']
	},
	{
		title: '성능 데이터 추세 분석',
		info: [
			['메뉴', '보고서 > 성능 데이터 추세 분석'],
			['액션', '`perftrend.list` (화면), `perftrend.graph` (그래프 데이터), `perftrend.export` (CSV)'],
			['기능', '호스트 패턴과 아이템 패턴으로 데이터 셋을 최대 10개 만들어 기간별 그래프를 그리고, 값을 CSV 로 내려받는다. 데이터 셋 옵션: 그래프 형식, 색, 너비, 포인트, 투명도, 채우기, 결손 데이터, Y축, 타임 시프트, 집계 함수/간격.'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 호스트/아이템만'],
			['내보내기', 'CSV. 기간 2시간 미만은 원본값(`data_history_*.csv`), 2시간 이상은 1시간 요약값(`data_trends_*.csv`)']
		],
		files: [
			['`actions/reports/perftrend/PerfTrendList.php`', '세 액션 공용 컨트롤러: 값 저장, 기간 계산, 그래프/CSV 분기'],
			['`includes/PerfTrendService.php`', '데이터 셋 정리, 그래프 생성(Zabbix 코어 `CSvgGraphHelper`), CSV 생성'],
			['`views/reports/perftrend.list.php`', '그래프 영역, [데이터 셋] [기간] 탭, [CSV 내보내기]'],
			['`views/js/reports/perftrend.list.js.php`', '데이터 셋 추가/삭제/정렬, 값이 바뀌면 그래프 다시 그리기, 값 말풍선']
		],
		flow: [
			'화면에서 값이 바뀌면 스크립트가 데이터 셋과 기간을 `perftrend.graph` 로 보낸다.',
			'값을 정리해 사용자 프로파일에 저장한다 (다음에 열면 그대로 복원).',
			'기간을 계산한다. 사용자 정의 기간이 아니면 최근 1시간.',
			'그래프: 호스트/아이템 패턴이 있는 데이터 셋을 Zabbix 코어 그래프 함수(`CSvgGraphHelper`)에 넘겨 SVG, 범례, 말풍선 데이터를 만든다.',
			'CSV: 패턴으로 아이템을 찾고(`host.get`, `item.get`), 줄 수를 세어 한도(`max_csv_rows`)를 확인한 뒤 파일을 만든다.',
			'CSV 는 아이템마다 [제목 줄 + 값 줄 + 빈 줄] 로 쓰고, 아이템은 "호스트 아이템" 이름순이다.'
		],
		api: [
			['`host.get`', '`output [name]`, `search {name: 호스트 패턴}`, `searchWildcardsEnabled`, `searchByAny`', 'CSV 대상 호스트'],
			['`item.get`', '`output [itemid, hostid, name_resolved, value_type]`, `webitems`, `filter {value_type: 실수, 정수}`, `search {name_resolved: 아이템 패턴}`, `sortfield name`, `limit 50`', 'CSV 대상 아이템 (데이터 셋별 최대 50개)'],
			['코어 `CSvgGraphHelper`', '내부에서 `host.get`, `item.get`, 이력 조회 (그래프 전체 최대 50개 아이템)', '그래프 SVG']
		],
		sql: [
			['`history`, `history_uint` (2시간 미만)', '`COUNT(*)` 로 줄 수 확인 후 `clock, value` (`itemid`, 기간 조건, `ORDER BY clock`)', 'CSV 원본값'],
			['`trends`, `trends_uint` (2시간 이상)', '`clock, value_min, value_avg, value_max`', 'CSV 1시간 요약값']
		],
		items: [
			['호스트 패턴', '호스트 표시명 부분 일치, `*` 와일드카드, 여러 개는 OR', '사용자 입력 (데이터 셋)'],
			['아이템 패턴', '아이템 이름(매크로 적용) 부분 일치, `*` 와일드카드, 여러 개는 OR', '사용자 입력 (숫자형 아이템만)']
		],
		itemsHead: ['조회 기준', '일치 방식', '정의 위치'],
		columns: '화면: 그래프 + 범례. CSV 원본값 열: HOST, ITEM, 수집시간, 값 / 요약값 열: HOST, ITEM, 집계시간, 최소, 평균, 최대',
		profile: '`web.dmove.perftrend.datasets`, `web.dmove.perftrend.period`',
		conf: ['`conf/perftrend.conf.php`']
	},
	{
		title: '일일점검 (CPU / Memory 사용률 Top 10 포함)',
		info: [
			['메뉴', '보고서 > 일일점검'],
			['액션', '`dailycheck.list` (화면, `period=0/1/2` 로 D-1, D-2), `dailycheck.top` (Top 10 팝업, `metric=cpu/memory`)'],
			['기능', '점검 구간(어제 07:00:00 ~ 오늘 06:59:59) 동안 점검 항목 7개의 점검대상 / 정상 / 장애발생 호스트 수를 보여 준다. [CPU 사용률 Top 10] [Memory 사용률 Top 10] 팝업은 어제 하루 평균 사용률 상위 10대.'],
			['점검 항목', 'OS기동상태, 업무솔루션 프로세스 기동여부, Disk Usage 90% 초과, Disk Usage 전일 대비 30% 급증, CPU Usage(업무시간) 전일 대비 20% 급증, Paging space 기준 초과(1%), 이중화 솔루션 상태'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 호스트만'],
			['내보내기', '없음']
		],
		files: [
			['`actions/reports/dailycheck/DailyCheckList.php`', '점검 구간 계산, 항목별 트리거/이벤트 조회와 호스트 수 계산 (항목 목록 `CHECKS`)'],
			['`actions/reports/dailycheck/DailyCheckTop.php`', 'CPU / Memory 사용률 Top 10 (`ServerUsageService` 사용)'],
			['`views/reports/dailycheck.list.php`', '날짜, [D-1] [D-2], 점검 표, 장애발생 호스트 말풍선(Zabbix 장애 화면 링크), Top 10 버튼'],
			['`views/reports/dailycheck.top.php`', 'Top 10 팝업 표'],
			['`views/js/reports/dailycheck.list.js.php`', 'Top 10 팝업 열기']
		],
		flow: [
			'점검 구간 = 오늘 06:59:59 − period 일을 끝으로 하는 24시간.',
			'항목 7개마다 `conf/dailycheck.conf.php` 의 태그(이름 = 값)가 달린 트리거를 `trigger.get` 으로 찾는다. 그 트리거의 호스트가 점검대상이다.',
			'`event.get` 으로 그 트리거 중 구간 안에 장애(PROBLEM) 이벤트가 있었던 트리거를 찾는다. 그 호스트가 장애발생 호스트다.',
			'정상 = 점검대상 − 장애발생. 장애발생 숫자에 호스트 목록과 Zabbix 장애 화면 링크(같은 태그, 같은 구간)를 단다.',
			'Top 10: `host.get` 으로 활성 호스트를 구하고, CPU 또는 메모리 사용률 아이템의 어제 0~24시 `trends` 평균을 집계해 큰 순서로 10대를 보여 준다.'
		],
		api: [
			['`trigger.get`', '`output [triggerid]`, `tags [{tag, value, operator: 같음}]`, `templated false`, `selectHosts [hostid, name]`', '항목별 점검대상 호스트'],
			['`event.get`', '`countOutput`, `groupBy [objectid]`, `source/object: 트리거`, `objectids`, `value: 장애`, `time_from`, `time_till`', '구간 안에 장애가 난 트리거 → 장애발생 호스트'],
			['`host.get` (Top 10)', '`output [hostid, name, description]`, `filter {status: 모니터링}`, `selectInterfaces [ip, main, type]`', 'Top 10 대상 호스트'],
			['`item.get` (Top 10)', '저사용/고사용과 같음 (정확히 일치 + 앞부분 일치)', 'CPU / 메모리 사용률 아이템']
		],
		sql: [
			['`trends`, `trends_uint` (Top 10)', '어제 00:00:00 ~ 23:59:59, 아이템별 시간 평균의 평균', 'Top 10 사용률'],
			['ITSM 표 (Top 10)', '`SELECT id, ci_name, ip_address, description`', 'Description']
		],
		items: [
			['트리거 태그 `REPORTS` = `OS_REBOOT`', '태그 이름·값 정확히 일치', 'OS기동상태'],
			['`REPORTS` = `PROC_DOWN`', '〃', '업무솔루션 프로세스 기동여부'],
			['`REPORTS` = `DISK_USAGE`', '〃', 'Disk Usage 90% 초과'],
			['`REPORTS` = `FS_DIFF`', '〃', 'Disk Usage 전일 대비 30% 급증'],
			['`REPORTS` = `CPU_DIFF`', '〃', 'CPU Usage(업무시간) 전일 대비 20% 급증'],
			['`REPORTS` = `PAGING_SPACE`', '〃', 'Paging space 기준 초과(1%)'],
			['`REPORTS` = `HA_SOLUTION`', '〃', '이중화 솔루션 상태'],
			['CPU: `100-system.cpu.util[all,idle,avg1]`, `system.cpu.util` / `system.run[cat /zabbix/script/res_vmstat.log|awk`', '정확히 일치 / 앞부분 일치', 'CPU Top 10 (`serverusage.conf.php`)'],
			['메모리: `vm.memory.size[pused]`, `system.run[/zabbix/shells/MEM_COMP.sh]`', '정확히 일치', 'Memory Top 10 (`serverusage.conf.php`)']
		],
		itemsHead: ['트리거 태그 / 아이템 키', '일치 방식', '점검 항목 / 용도'],
		columns: '점검 표: 점검항목, 정상호스트, 장애발생 호스트, 점검대상(*전체호스트). Top 10: No, 호스트, IP, Description, 사용률(%)',
		profile: '사용하지 않음',
		conf: ['`conf/dailycheck.conf.php`', '`conf/serverusage.conf.php` (Top 10 아이템 키)', '`conf/itsm.conf.php` (Top 10 Description)']
	},
	{
		title: 'Peak 이벤트 분석',
		info: [
			['메뉴', '보고서 > Peak 이벤트 분석'],
			['액션', '`peakevent.list`, `peakevent.export`'],
			['기능', '기간 안의 트리거 상태 변경(장애 + 복구) 횟수를 트리거별로 세어 많은 순으로 상위 100개를 보여 준다. 필터: 호스트 그룹, 호스트, Peak이벤트 유형(이름), 심각도.'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 호스트만'],
			['내보내기', 'CSV (`peak_event_YYYYmmdd_HHMMSS.csv`)']
		],
		files: [
			['`actions/reports/peakevent/PeakEventList.php`', '기간/필터 처리, 이벤트 집계, 상위 100개, 내보내기'],
			['`views/reports/peakevent.list.php`', 'Zabbix 시간 선택기, 필터, 표 (호스트/트리거에 Zabbix 메뉴)']
		],
		flow: [
			'Zabbix 시간 선택기 기간과 필터를 저장하고 읽는다.',
			'`event.get` 을 장애 / 복구 이벤트로 두 번 호출해 트리거별 개수를 더한다.',
			'심각도를 골랐으면 `trigger.get` 으로 그 심각도의 트리거만 남긴다.',
			'개수 내림차순으로 상위 100개(`MAX_ROWS`)를 고른다.',
			'`trigger.get` 으로 트리거 이름·심각도·호스트를, `host.get` 으로 호스트 설명과 대표 IP 를 읽는다.',
			'개수 내림차순, 이름, 심각도 순으로 정렬해 표 또는 CSV 로 출력한다.'
		],
		api: [
			['`event.get` × 2', '`countOutput`, `groupBy [objectid]`, `source/object: 트리거`, `time_from`, `time_till`, `value` 1(장애) / 0(복구), 그룹(하위 포함)/호스트, `search {name}`', '트리거별 상태 변경 횟수'],
			['`trigger.get` (심각도)', '`triggerids`, `filter {priority: 선택 심각도}`', '심각도 필터'],
			['`trigger.get` (상세)', '`output [triggerid, description, priority]`, `selectHosts [hostid, name]`, `expandDescription`', '이벤트 유형(트리거 이름), 심각도, 호스트'],
			['`host.get`', '`output [hostid, description]`, `selectInterfaces [ip, main, type]`', 'Description(호스트 설명), 대표 IP']
		],
		sql: [],
		items: [
			['Peak이벤트 유형 입력', '이벤트 이름 부분 일치', '사용자 입력'],
			['심각도', '선택한 심각도 (선택 없으면 전체)', '사용자 입력']
		],
		itemsHead: ['조회 기준', '일치 방식', '정의 위치'],
		columns: '호스트, IP 주소, Description, Peak이벤트 유형, 심각도(색 표시), 상태 변경 횟수',
		profile: '`web.dmove.peakevent.filter` (기간), `web.dmove.peakevent.filter.*` (필터)',
		conf: ['없음 (표시 건수 100 은 코드 상수)']
	},
	{
		title: '윈도우즈 패치 현황 (상세 팝업 포함)',
		info: [
			['메뉴', '보고서 > 윈도우즈 패치 현황'],
			['액션', '`winpatch.list`, `winpatch.export`, `winpatch.detail` (상세보기 팝업)'],
			['기능', '수집월을 골라 윈도우 서버별로 그달에 설치 패치 목록이 수집되었는지 보여 주고, [상세보기] 로 패치 목록 표(Caption ~ ServicePackInEffect)를 띄운다. HotFix ID 로 특정 패치가 있는 서버를 찾는다.'],
			['대상', '인벤토리 OS 에 "windows" 가 들어 있는 호스트'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 호스트만'],
			['내보내기', 'CSV (`windows_patch_YYYYmmdd_HHMMSS.csv`)']
		],
		files: [
			['`actions/reports/winpatch/WinPatchList.php`', '목록 화면, 내보내기'],
			['`actions/reports/winpatch/WinPatchDetail.php`', '상세보기 팝업'],
			['`includes/WinPatchService.php`', '목록 행, 상세 값 조회, 패치 목록 글을 표로 나누기'],
			['`views/reports/winpatch.list.php`', '필터(그룹/호스트, HotFix ID, 수집월), 표, 페이징'],
			['`views/reports/winpatch.detail.php`', '팝업 표'],
			['`views/js/reports/winpatch.list.js.php`', '[상세보기] 팝업 열기']
		],
		flow: [
			'수집월(기본 지난달 1일)을 받아 그날 00:00:00 ~ 그달 말일 23:59:59 를 기간으로 한다.',
			'`host.get` 으로 인벤토리 OS 에 windows 가 있는 호스트를 찾는다.',
			'`item.get` 으로 패치 목록 아이템(`item_key`)을 찾는다.',
			'SQL 한 번으로 기간 안에 값이 있는 아이템을 찾는다. HotFix ID 를 넣었으면 가장 최근 값에 그 글자가 있는지도 본다.',
			'ITSM Description 을 붙이고 이름순 정렬 후 페이지로 나눈다.',
			'상세보기: `history.get` 으로 기간 안의 가장 최근 값을 읽고, 제목 줄의 열 위치로 잘라 표로 만든 뒤 InstalledOn 최근 순으로 정렬한다.'
		],
		api: [
			['`host.get`', '`output [hostid, name]`, `selectInterfaces [ip, main, type]`, `searchInventory {os: windows}`, 그룹/호스트 조건', '대상 윈도우 호스트, IP'],
			['`item.get`', '`output [itemid, hostid, value_type]`, `filter {key_: item_key}`', '패치 목록 아이템'],
			['`history.get` (상세)', '`output [clock, value]`, `history: value_type`, `itemids`, `time_from/till`, `sortfield clock DESC`, `limit 5`', '기간 안 가장 최근 패치 목록 값'],
			['`hostgroup.get`, `host.get`', '이름 조회', '필터 선택 칸 표시']
		],
		sql: [
			['`history_str` 또는 `history_text`', '`SELECT DISTINCT itemid` 기간 안, 빈 값 제외\nHotFix ID 입력 시: 아이템별 최신 값(`MAX(clock)`)에 `UPPER(value) LIKE %입력값%`', '목록의 패치 파일 유무'],
			['ITSM 표', '`SELECT id, ci_name, ip_address, description`', 'Description']
		],
		items: [
			['`vfs.file.contents[C:\\Program Files\\zabbix\\script\\Result\\Win_Update_All.txt,ANSI]`', '정확히 일치', '`winpatch.conf.php` `item_key`'],
			['인벤토리 `os`', '"windows" 부분 일치', '코드 (대상 호스트 선정)']
		],
		itemsHead: ['아이템 키 / 데이터', '일치 방식', '정의 위치'],
		columns: '목록: 호스트(정렬), IP, Description, Patch File명(상세보기 / 없음). CSV: Host, IP, Description. 상세: `columns` 10개 열',
		profile: '`web.dmove.winpatch.*` (필터, 정렬)',
		conf: ['`conf/winpatch.conf.php`', '`conf/itsm.conf.php` (Description)']
	},
	{
		title: 'CPU/Memory 전체 사용률 추출',
		info: [
			['메뉴', '보고서 > CPU/Memory 전체 사용률 추출'],
			['액션', '`usageexport.list` (화면), `usageexport.export` (CSV / zip 스트리밍)'],
			['기능', '그룹/호스트, 항목(CPU+메모리 / CPU / 메모리), 시간(업무시간 / 전체), 기간을 골라 수집 값 원본을 CSV 로 내려받는다. 화면에 예상 줄 수와 100줄 미리보기를 보여 준다. 100만 줄이 넘으면 나눠서 zip 하나로 받는다.'],
			['권한', 'Zabbix User 이상 (게스트 제외). 사용자 권한으로 볼 수 있는 활성 호스트만'],
			['파일', '열 `host,item,clock,value`, UTF-8 (BOM 없음), 시각은 DB 시간대 `YYYY-MM-DD HH24:MI:SS`\n파일명 `export_YYYYmmddHHMMSS00.csv`, 나눌 때 `export_YYYYmmddHHMMSS.zip` (안에 `…00.csv`, `…01.csv` …, 제목 줄은 첫 파일만)']
		],
		files: [
			['`actions/reports/usageexport/UsageExportList.php`', '기간/필터 처리, 화면 또는 내보내기 분기'],
			['`includes/UsageExportService.php`', '대상 아이템 계획, 줄 수 계산, 미리보기, 스트리밍 출력'],
			['`views/reports/usageexport.list.php`', '시간 선택기, 필터, 예상 줄 수 안내, 미리보기 표'],
			['`views/export/layout.stream.php`', '파일을 서버에 만들지 않고 DB 에서 읽는 대로 브라우저로 전송'],
			['`includes/export/ZipStreamWriter.php`', '나눠 받을 때 zip 을 스트리밍으로 생성']
		],
		flow: [
			'기간(기본 최근 5일)과 필터를 저장하고 읽는다.',
			'`host.get` 으로 활성 호스트, `item.get` 으로 conf 의 CPU/메모리 키와 정확히 같은 숫자형 아이템을 찾는다.',
			'예상 줄 수 = 아이템마다 기간(초) ÷ 수집 간격(못 읽으면 `assumed_interval`). 기간이 93일을 넘거나 대상이 없으면 내보내기를 막는다.',
			'화면: 미리보기 100줄, 이력 보관 기간 경고, 나눠 받기 안내를 보여 준다.',
			'[CSV 내보내기]: 실제 줄 수(`COUNT`)를 세어 `max_rows`(1000만) 이하인지 확인하고, `split_rows`(100만) 를 넘으면 zip 으로 나눈다.',
			'`history`, `history_uint` 를 약 20만 줄씩 나눠 읽으며 바로 내보낸다 (서버 임시 파일, 셸 실행 없음).'
		],
		api: [
			['`host.get`', '`output [hostid, name]`, `filter {status: 모니터링}`, 그룹/호스트 조건', '대상 호스트 (CSV host 열)'],
			['`item.get`', '`output [itemid, hostid, name, value_type, delay, history]`, `filter {key_: 키 목록, value_type: 실수, 정수}`', '대상 아이템 (CSV item 열, 줄 수 어림, 보관 기간)'],
			['`hostgroup.get`, `host.get`', '이름 조회', '필터 선택 칸 표시']
		],
		sql: [
			['`history`, `history_uint`', '`itemid, to_char(to_timestamp(clock)), value`, 기간 조건, 업무시간이면 시각 9 이상 18 미만, `ORDER BY itemid, clock`', 'CSV 값'],
			['`history`, `history_uint`', '`COUNT(*)` (같은 조건)', '실제 줄 수 확인']
		],
		items: [
			['`system.cpu.util`', '정확히 일치', '`usageexport.conf.php` `cpu_item_keys`'],
			['`100-system.cpu.util[all,idle,avg1]`', '정확히 일치', '〃'],
			['`vm.memory.size[pused]`', '정확히 일치', '`memory_item_keys`'],
			['`system.run[/zabbix/script/MEMORY_USAGE.sh]`', '정확히 일치', '〃']
		],
		itemsHead: ['아이템 키', '일치 방식', '정의 위치'],
		columns: '미리보기와 CSV: host, item, clock, value',
		profile: '`web.dmove.usageexport.filter` (기간), `web.dmove.usageexport.filter.*` (필터)',
		conf: ['`conf/usageexport.conf.php`']
	},
	{
		title: '장기 미접속 계정 현황',
		info: [
			['메뉴', '유저 > 장기 미접속 계정 현황 (유저 메뉴 바로 아래)'],
			['액션', '`userunconnect.list`'],
			['기능', '설정 일수(기본 60일) 동안 접속하지 않은 계정을 보여 준다. 필터: 로그인 이름, 이름, 성, 유저 종류, 유저 그룹.'],
			['권한', '"유저 > 유저" 화면 권한이 있는 역할 (메뉴도 이 권한이 있을 때만 표시)'],
			['내보내기', '없음']
		],
		files: [
			['`actions/users/userunconnect/UserUnconnectList.php`', '기준 계산, 대상 계정 조회, 필터, 정렬, 페이징'],
			['`views/users/userunconnect.list.php`', '필터, 기준 안내, 보관 기간 경고, 표']
		],
		flow: [
			'기준 시각 = 현재 − `inactive_days` 일.',
			'기준 시각 이후 세션 접속 기록이 없는 계정을 찾는다 (`exclude_userids` 제외).',
			'`created_check` 에 따라 최근에 만든 계정을 뺀다 (감사 로그의 "유저 추가" 기록).',
			'`user.get` 으로 이름, 그룹, 역할을 읽고 이름 검색과 그룹 조건을 적용한다.',
			'계정별 마지막 접속 시각을 읽고, 유저 종류 필터와 정렬을 적용해 페이지로 나눈다.',
			'감사 로그 또는 세션 보관 기간이 기준 일수보다 짧으면 경고를 띄운다.'
		],
		api: [
			['`user.get`', '`output [userid, username, name, surname]`, `search {username, name, surname}`, `usrgrpids`, `selectUsrgrps`, `selectRole [type]`', '계정 정보, 그룹, 유저 종류'],
			['`usergroup.get`', '`output [usrgrpid, name]`', '유저 그룹 선택 목록']
		],
		sql: [
			['`users`, `sessions`', '`sessions.lastaccess` 가 기준 이후인 기록이 없는 `userid` (제외 계정 빼고)', '장기 미접속 계정'],
			['`auditlog`', '`action=0`(추가), `resourcetype=0`(유저), `resourceid=userid`, `clock` 기준 비교', '최근 생성 계정 제외'],
			['`sessions`', '`userid` 별 `MAX(lastaccess)`', '최근접속일시']
		],
		items: [],
		columns: '로그인 이름(유저 편집 링크), 이름, 성, 유저 종류, 그룹, 최근접속일시 (기록이 없으면 "-")',
		profile: '`web.dmove.userunconnect.*` (필터, 정렬)',
		conf: ['`conf/userunconnect.conf.php`']
	}
];
