// Zabbix 5 -> 7.0.26 이관 산출물 (화면별 AS-IS / TO-BE) 워드 생성
const fs = require('fs');
const {
	Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, WidthType, ShadingType,
	AlignmentType, HeadingLevel, LevelFormat, PageOrientation, BorderStyle, PageBreak,
	TableOfContents, Footer, PageNumber, Header
} = require('docx');

const FONT = 'Malgun Gothic';
const MONO = 'Consolas';
const CONTENT_W = 16838 - 2 * 1000; // A4 가로, 좌우 여백 1000
const HEAD_FILL = 'D9E2F3';
const SUB_FILL = 'F2F2F2';

// `코드` 부분은 고정폭 글꼴로
function runs(text, opts = {}) {
	const parts = String(text).split('`');
	return parts.filter((p, i) => p !== '' || i === 0).map((p, i) => new TextRun({
		text: p,
		font: i % 2 === 1 ? MONO : FONT,
		size: opts.size || (i % 2 === 1 ? 17 : 18),
		bold: opts.bold,
		color: opts.color
	}));
}

const P = (text, opts = {}) => new Paragraph({
	children: runs(text, opts), spacing: {before: 40, after: 80}, alignment: opts.align
});
const H1 = (t) => new Paragraph({heading: HeadingLevel.HEADING_1, children: [new TextRun({text: t, font: FONT})]});
const H2 = (t) => new Paragraph({heading: HeadingLevel.HEADING_2, children: [new TextRun({text: t, font: FONT})]});
const H3 = (t) => new Paragraph({heading: HeadingLevel.HEADING_3, children: [new TextRun({text: t, font: FONT})]});
const B = (t) => new Paragraph({numbering: {reference: 'bul', level: 0}, children: runs(t), spacing: {after: 40}});
const BREAK = () => new Paragraph({children: [new PageBreak()]});

const border = {style: BorderStyle.SINGLE, size: 4, color: 'A6A6A6'};
const borders = {top: border, bottom: border, left: border, right: border};

// ratios: 열 너비 비율
function table(headers, rows, ratios) {
	const total = ratios.reduce((a, b) => a + b, 0);
	const widths = ratios.map(r => Math.floor(CONTENT_W * r / total));
	widths[widths.length - 1] += CONTENT_W - widths.reduce((a, b) => a + b, 0);

	const cell = (text, i, head, fill) => new TableCell({
		borders,
		width: {size: widths[i], type: WidthType.DXA},
		shading: fill ? {fill, type: ShadingType.CLEAR, color: 'auto'} : undefined,
		margins: {top: 50, bottom: 50, left: 90, right: 90},
		children: String(text).split('\n').map(line => new Paragraph({
			children: runs(line, {bold: head}), spacing: {before: 0, after: 0}
		}))
	});

	return new Table({
		width: {size: CONTENT_W, type: WidthType.DXA},
		columnWidths: widths,
		rows: [
			new TableRow({tableHeader: true, children: headers.map((h, i) => cell(h, i, true, HEAD_FILL))}),
			...rows.map(r => new TableRow({
				children: r.map((c, i) => cell(c, i, false, i === 0 ? SUB_FILL : null))
			}))
		]
	});
}
const GAP = () => new Paragraph({children: [], spacing: {after: 120}});

// ─────────────────────────────────────────────────────────────────────────────
// 화면별 데이터
// ─────────────────────────────────────────────────────────────────────────────
const M = 'ui/modules/dmove/';

const screens = [
	{
		title: 'SW 인벤토리',
		info: [
			['메뉴', '인벤토리 > SW 인벤토리 (5버전 메뉴명 "SW 인벤토리 관리")'],
			['주소', 'AS-IS `zabbix.php?action=swinventories`\nTO-BE `zabbix.php?action=swinventory.list`'],
			['하는 일', 'ITSM 서버 목록을 기준으로, 서버마다 Zabbix 등록(Agent 설치) 여부와 OS / WEB / WAS / DB / 이중화 솔루션을 한 표로 보여 준다. Zabbix 에 없는 서버는 담당자가 Agent "미설치/예외"와 사유를 입력한다.'],
			['데이터', 'ITSM 표(`itsm_info`, 읽기만), Zabbix `hosts` / `host_inventory`, Agent 상태 표 `extends_agent`(읽기/쓰기)'],
			['내보내기', 'AS-IS CSV → TO-BE CSV, Excel'],
			['권한', 'AS-IS 누구나 → TO-BE "인벤토리 > 호스트" 화면 권한이 있는 역할']
		],
		map: [
			['`CControllerSwinventories.php`', '화면 컨트롤러', '`actions/inventory/swinventory/SwInventoryList.php`'],
			['`CControllerSWInventCSV` (미수령)', 'CSV 컨트롤러', '같은 컨트롤러 + 공용 내보내기(`includes/export/*`), 액션 `swinventory.export`'],
			['뷰 `inventory/swinventories` (미수령), 규칙 `conf/rules/swinventory.json`', '화면/열 정의', '`views/inventory/swinventory.list.php`'],
			['트레잇 `CHyundaiInventoris.php`, `CHyundaiMiddle.php`', '조회, ITSM-Zabbix 매칭, 필터, 정렬', '`includes/SwInventoryService.php`'],
			['클래스 `CHyundaiKey.php` (인벤토리 부분)', 'OS/WEB/WAS/DB/이중화 값 결정', '`includes/SoftwareResolver.php` (`INVENTORY_FIELDS`)'],
			['트레잇 `CHyundaiItms.php`', 'ITSM 표 조회 (스키마/표 이름이 소스에 고정)', '`includes/ItsmRepository.php` + `conf/itsm.conf.php`'],
			['트레잇 `CHyundaiFilter.php`, `CHyundai.php`', '필터, 표 출력 도우미', '코어 `CFilter`, `CTableInfo` + `includes/filter/HostFilter.php`'],
			['클래스 `CHyundaiHostAgent.php`', 'Agent 판정, `extends_agent` 존재 확인/생성/조회/저장', '`includes/AgentStatusRepository.php`, `SwInventoryService::applyAgentStatus()`'],
			['`CControllerPopupAgent.php`, 뷰 `report/popup.agent`, `popup.agent.js`', 'Agent 미설치/예외 입력 창', '`actions/inventory/swinventory/AgentEdit.php`, `AgentSave.php`, `views/inventory/swinventory.agent.php`, `views/js/inventory/swinventory.list.js.php`'],
			['`swinventory.sql` (DB 뷰)', '참고용 DB 뷰 (PHP 에서 쓰지 않음)', '쓰지 않음'],
			['(소스 안 CREATE TABLE)', '`extends_agent` 표 정의', '`AgentStatusRepository::createTable()` + `sql/extends_agent.sql`(수동용)']
		],
		changes: [
			['ITSM 표 위치', '트레잇 소스에 스키마/표 이름 고정', '`conf/itsm.conf.php` 설정. 글자 검사, 표 존재 확인'],
			['ITSM 을 읽을 수 없을 때', '빈 목록', '같음 (빈 목록 + 오류 안내)'],
			['IP / Description', 'ITSM 값', '같음 (ITSM 값만)'],
			['Agent 상태 키', '`itsm_` + ITSM id', '같음. ID 가 비었거나 20자를 넘는 줄은 입력 링크를 달지 않음 (5버전은 서로 덮어씀)'],
			['`extends_agent` 표', '화면을 열 때 없으면 생성', '같음. 권한이 없어 못 만들면 안내 + `sql/extends_agent.sql`'],
			['Agent 상태 조회', '서버마다 쿼리 1번, 값을 SQL 에 이어 붙임', '한 번에 조회, 값은 `zbx_dbstr()` 로 감쌈'],
			['저장', '검사 없음', 'CSRF, 권한, 키 형식, ITSM 에 있는 ID 인지 검사'],
			['매칭 안 된 행 표시명', '앞 행 값이 남는 버그', '빈칸'],
			['내보내기', 'CSV 전용 컨트롤러', '같은 컨트롤러, CSV + Excel']
		],
		conf: ['`conf/itsm.conf.php` (ITSM 스키마/표)', '`conf/swinventory.conf.php` (Agent 상태 표 위치)']
	},
	{
		title: '서버 시간 확인',
		info: [
			['메뉴', '보고서 > 서버 시간 확인'],
			['주소', 'AS-IS `zabbix.php?action=uptime.view`\nTO-BE `zabbix.php?action=uptime.list`'],
			['하는 일', '`system.uptime` 아이템으로 서버별 현재 시각과 기동 시각, 가동 일수를 보여 준다. "N day 이상" 필터.'],
			['데이터', 'API `host.get`, `item.get` (lastvalue)'],
			['내보내기', '없음 (5버전도 없음)'],
			['권한', 'Zabbix User 이상, 게스트 제외']
		],
		map: [
			['`CControllerUptime.php` (부모), `CControllerUptimeView.php`', '화면 컨트롤러 (코어 "최근 데이터" 복사본)', '`actions/reports/uptime/UptimeList.php`'],
			['`CControllerUptimeViewRefresh` (미수령)', '자동 새로 고침', '옮기지 않음'],
			['뷰 `monitoring.uptime.view(.refresh)` (미수령)', '화면', '`views/reports/uptime.list.php`']
		],
		changes: [
			['컨트롤러', '코어 "최근 데이터" 화면 복사, 쓰지 않는 코드 많음', '이 화면에 필요한 조회만'],
			['가동 일수 계산', '아이템마다 SQL 1번 (`date_part`)', 'PHP 계산 `intdiv(초, 86400)`. 결과 같음'],
			['조회 개수', '"검색/필터 결과 제한"(기본 1000) + 1', '제한 없음 (뒤쪽이 잘리지 않음)'],
			['인벤토리 꺼진 호스트', '빠짐', '같음 (5버전대로)'],
			['IP', 'Agent → SNMP → JMX → IPMI 순', '같은 규칙']
		],
		conf: ['없음 (`system.uptime` 은 표준 키라 코드 상수)']
	},
	{
		title: '저사용 서버 사용현황',
		info: [
			['메뉴', '보고서 > 저사용 서버 사용현황'],
			['주소', 'AS-IS `zabbix.php?action=lowserver`\nTO-BE `zabbix.php?action=lowserver.list`'],
			['하는 일', '기간 동안 CPU 평균과 Peak 가 기준 이하인 서버를 찾는다. 업무시간 / 업무외시간 / 전체 선택. [기준설정] 으로 사용자마다 기준값 변경.'],
			['판정', '평균 ≤ 30% 그리고 Peak ≤ 70% (기준값은 [기준설정] 또는 conf). 일평균 = 시간 평균의 평균, 일 Peak = 시간 최대의 최대, 기간 평균 = 일평균의 평균, Peak = 일 Peak 의 최대'],
			['데이터', 'AS-IS 일별 요약표 `extends_trends_day` (배치 `batch.sql`)\nTO-BE Zabbix 표준 `trends`, `trends_uint` 직접 집계 (5분 캐시)'],
			['내보내기', 'AS-IS CSV → TO-BE CSV, Excel'],
			['권한', 'Zabbix User 이상. 비활성 호스트 제외 (2026-11-30)']
		],
		map: [
			['`CControllerLowserver.php`', '화면 컨트롤러', '`actions/reports/lowserver/LowServerList.php` + 공통 `actions/reports/serverusage/ServerUsageController.php`'],
			['트레잇 `CHyundaiLowserver.php`, 클래스 `CHyundaiCPU.php`, 트레잇 `CHyundaiData` (미수령)', 'CPU 집계', '`includes/ServerUsageService.php`, `includes/UsageCache.php`'],
			['`batch.sql` (DB 함수), 요약표 `extends_trends_day`', '일별 요약표 채우기', '없앰. `trends` 를 바로 집계'],
			['`CHyundaiKey.php` 의 `serverCpuUsage()`', 'CPU 아이템 키 목록', '`conf/serverusage.conf.php` 의 `cpu_item_keys`'],
			['`CControllerPopupLowserver` + `popup.lowserver.php`', '[기준설정] 창', '`actions/reports/serverusage/ThresholdEdit.php`, `ThresholdSave.php`, `views/reports/serverusage.threshold.php`, `includes/ServerUsageThresholds.php`'],
			['`CControllerLowserverCSV`, 뷰 `server.view.csv` (미수령)', 'CSV', '공용 내보내기, 액션 `lowserver.export`'],
			['뷰 `report/lowserver`, 규칙 `lowserver.json` (미수령)', '화면', '`views/reports/serverusage.list.php` (저사용/고사용 공용), `views/js/reports/serverusage.list.js.php`'],
			['`CHyundaiItms.php`', 'ITSM Description', '`includes/ItsmRepository.php`']
		],
		changes: [
			['집계 방식', '요약표를 배치로 쌓고 화면은 그 표를 읽음', '요약표 없이 `trends` + `trends_uint` 를 바로 집계. 배치 불필요'],
			['요약표 배치 오류', '하루 시작이 `trends` 첫 시각 기준이라 업무시간 구간이 밀릴 수 있음, 매번 전체 재계산', '사용자 시간대 자정 기준으로 SQL 에서 계산'],
			['업무시간', '월~금 9~18시. Peak 는 업무일 하루 전체 최대', '같음 (`business_peak_whole_day=true`)'],
			['판정식', '`avg > 기준 || max > 기준` 이면 제외', '같음 (`<=` 그리고 `<=`)'],
			['기준값 저장', '사용자 프로파일 `web.report.server.cpulow`, `peaklow`', '같은 프로파일 키. 없으면 conf 기본값'],
			['CPU 아이템이 둘 이상', '조회 결과 첫 줄', '기간 평균이 큰 쪽 (사용자 결정)'],
			['정수형 아이템', '`trends` 만', '`trends_uint` 도 읽음'],
			['비활성 호스트', '포함', '제외 (2026-11-30 사용자 요청)'],
			['기간 검사', '없음', '시작 > 끝, 366일 초과면 조회 안 함']
		],
		conf: ['`conf/serverusage.conf.php` (아이템 키, 기준, 업무시간, 최대 기간)', '`conf/itsm.conf.php` (Description)']
	},
	{
		title: '고사용 서버 사용현황',
		info: [
			['메뉴', '보고서 > 고사용 서버 사용현황'],
			['주소', 'AS-IS `zabbix.php?action=highserver`\nTO-BE `zabbix.php?action=highserver.list`'],
			['하는 일', '기간 동안 CPU 평균과 Peak 가 기준 이상인 서버를 찾는다. 저사용과 같은 집계, 판정만 반대.'],
			['판정', '평균 ≥ 50% 그리고 Peak ≥ 70% ("그리고" 는 가정. 기준값과 "이상" 은 5버전 화면에서 확인)'],
			['데이터', '저사용과 같음'],
			['내보내기', 'CSV, Excel'],
			['권한', 'Zabbix User 이상. 비활성 호스트 제외']
		],
		map: [
			['`CControllerHighserver.php` (Lowserver 복사본, cpuhigh 50 / peakhigh 70)', '화면 컨트롤러', '`actions/reports/highserver/HighServerList.php` + `ServerUsageController.php`'],
			['규칙 `highserver.json`', '열 정의 (호스트, IP, description, 평균CPU, Peak)', '`views/reports/serverusage.list.php` (같은 5열)'],
			['`CControllerHighserverCSV` (미수령)', 'CSV', '공용 내보내기, 액션 `highserver.export`'],
			['`popup.lowserver.php`', '[기준설정] 창 (저사용과 공용)', '`ThresholdEdit.php`, `ThresholdSave.php`']
		],
		changes: [
			['공통 부분', '저사용과 같음', '저사용 표 참고'],
			['판정 조건', '평균 50 이상, Peak 70 이상 (그리고/또는 미확인)', '평균 ≥ 50 그리고 Peak ≥ 70']
		],
		conf: ['`conf/serverusage.conf.php` (`thresholds.high_avg`, `high_peak` 등)']
	},
	{
		title: '성능 데이터 추세 분석',
		info: [
			['메뉴', '보고서 > 성능 데이터 추세 분석'],
			['주소', 'AS-IS `zabbix.php?action=data.analysis`\nTO-BE `zabbix.php?action=perftrend.list` (그래프 `perftrend.graph`, CSV `perftrend.export`)'],
			['하는 일', '호스트/아이템 패턴으로 데이터 셋을 여러 개 만들어 기간별 그래프를 그리고, 값을 CSV 로 받는다. 화면은 5.0 그래프 위젯 설정 화면 모양.'],
			['데이터', 'API `item.get`, 코어 그래프 함수(`CSvgGraphHelper`), CSV 는 `history` / `trends`(2시간 이상)'],
			['내보내기', 'CSV'],
			['권한', '로그인 사용자(게스트 제외), 볼 수 있는 호스트만']
		],
		map: [
			['`CControllerDataAnalysis.php`, `CControllerDashboardAbstract.php`', '화면/CSV 컨트롤러', '`actions/reports/perftrend/PerfTrendList.php`'],
			['`CControllerDashboardWidgetEdit.php`, `CControllerDataAnalysisSvgGraphView.php`, `CControllerWidgetSvgGraphView.php`', '5.0 위젯 설정/그래프 컨트롤러 복사본', '`includes/PerfTrendService.php` + 7.0 코어 `CSvgGraphHelper`'],
			['뷰 `monitoring.data.analysis.php`, `monitoring.dashboard.view.php`', '화면', '`views/reports/perftrend.list.php`'],
			['`data.analysis.js` (5.0 `class.dashboard.grid.js` 복사)', '데이터 셋 편집, 그래프 다시 그리기', '`views/js/reports/perftrend.list.js.php`'],
			['뷰 `monitoring.data.analysis.csv` (미수령)', 'CSV', '`perftrend.export` (layout.csv)'],
			['(없음)', '화면 모양', '`assets/css/dmove.css` 의 `.dm-pt-*` (다크 테마 포함)']
		],
		changes: [
			['그래프 그리기', '5.0 대시보드 위젯 코드 복사', '7.0 코어 그래프 함수 (5.0 코드는 7.0 에서 동작하지 않음)'],
			['데이터 셋 옵션', '색, 형식, 너비, 포인트, 투명도, 채우기, 결손 데이터, Y축, 타임 시프트, 집계', '같음'],
			['값 저장', '매번 빈 화면', '사용자별로 저장'],
			['CSV 권한', '검사 없이 DB 직접', 'API 로 볼 수 있는 호스트만'],
			['CSV SQL', '이름/기간을 SQL 에 이어 붙임', '아이템 ID 와 정수만'],
			['CSV 줄 수', '한도 없음', '100만 줄 (conf)']
		],
		conf: ['`conf/perftrend.conf.php` (`max_csv_rows`)']
	},
	{
		title: '일일점검 (CPU / Memory Top 10 포함)',
		info: [
			['메뉴', '보고서 > 일일점검'],
			['주소', 'AS-IS `zabbix.php?action=daily` (`&period1=1`, `&period2=1`)\nTO-BE `zabbix.php?action=dailycheck.list` (`&period=1`, `&period=2`), 팝업 `dailycheck.top`'],
			['하는 일', '어제 07:00 ~ 오늘 06:59:59 동안 점검 항목 7개(OS기동, 업무 프로세스, Disk 90%, Disk 30% 급증, CPU 20% 급증, Paging, 이중화)의 점검대상/장애 호스트 수를 보여 준다. [CPU 사용률 Top 10] [Memory 사용률 Top 10] 팝업.'],
			['데이터', '트리거 태그로 항목 구분. API `trigger.get`, `event.get`. Top 10 은 `trends` 집계'],
			['내보내기', '없음'],
			['권한', 'Zabbix User 이상. Top 10 은 비활성 호스트 제외']
		],
		map: [
			['`CControllerDaily.php`, 트레잇 `CHyundaiDaily.php`, `CDataItems.php`', '화면 컨트롤러, 항목 집계', '`actions/reports/dailycheck/DailyCheckList.php`'],
			['규칙 `daily.json`, 트레잇 안 태그 값', '항목 목록, 태그', '`DailyCheckList::CHECKS` + `conf/dailycheck.conf.php`'],
			['뷰 `report/daily` (미수령)', '화면', '`views/reports/dailycheck.list.php`, `views/js/reports/dailycheck.list.js.php`'],
			['`CControllerPopupTopCpu.php`, `CControllerPopupTopMemory.php`', 'Top 10 팝업 (거의 같은 컨트롤러 2개)', '`actions/reports/dailycheck/DailyCheckTop.php` 하나 (`metric=cpu/memory`)'],
			['뷰 `popup.topcpu.php`, `popup.topmemory.php`, `popup.topcpu.js`', 'Top 10 팝업 화면', '`views/reports/dailycheck.top.php`'],
			['`CHyundaiCPU.php`, `CHyundaiMemory.php`', 'Top 10 집계', '`includes/ServerUsageService.php`']
		],
		changes: [
			['기간 파라미터', '`period1`, `period2` 두 개', '`period=0/1/2` 하나'],
			['점검대상 계산', '태그-함수-아이템을 이어 붙인 SQL', '`trigger.get` (권한 적용)'],
			['장애 계산', '`events` 직접 SQL, 끝 시각 06:59:59 가 `<` 라 마지막 1초 빠짐', '`event.get`, 06:59:59 포함'],
			['이중화 항목 링크', 'Paging 태그로 링크 (오류)', '항목마다 자기 태그'],
			['호스트 링크 기간', '최근 5일 고정', '점검 구간 그대로'],
			['Top 10 값 없는 호스트', '0 으로 넣어 순위에 섞임', '값이 있는 호스트만'],
			['태그 값', '소스에 하드코딩', '`conf/dailycheck.conf.php`']
		],
		conf: ['`conf/dailycheck.conf.php` (트리거 태그 이름/값)', '`conf/serverusage.conf.php` (Top 10 의 CPU/메모리 키)']
	},
	{
		title: 'Peak 이벤트 분석',
		info: [
			['메뉴', '보고서 > Peak 이벤트 분석'],
			['주소', 'AS-IS `peak_event.php` (독립 PHP 파일)\nTO-BE `zabbix.php?action=peakevent.list`'],
			['하는 일', '기간 안 장애 이벤트를 트리거별로 세어 많은 순으로 상위 100개를 보여 준다. 그룹/호스트/유형/심각도 필터.'],
			['데이터', 'API `event.get`, `trigger.get`'],
			['내보내기', 'AS-IS 없음 → TO-BE CSV, Excel'],
			['권한', '로그인 사용자(게스트 제외)']
		],
		map: [
			['`peak_event.php` (코어 Top 100 triggers 복사)', '화면 전체 (조회 + 출력)', '`actions/reports/peakevent/PeakEventList.php`, `views/reports/peakevent.list.php`'],
			['routing.php → `CLegacyAction`', '독립 PHP 등록', 'manifest.json 액션 `peakevent.list`, `peakevent.export`']
		],
		changes: [
			['화면 형식', '코어 폴더에 독립 PHP 파일', '모듈 액션 (코어를 덮어쓰지 않음)'],
			['기간 저장', '코어 Top 100 화면과 같은 프로파일', '`web.dmove.peakevent.filter` 따로'],
			['동률 정렬', '이름, 심각도 순', '같음'],
			['심각도 기본값', '[4,3,2]', '전체 (사용자 결정)'],
			['내보내기', '없음', 'CSV, Excel 추가']
		],
		conf: ['없음 (표시 건수 100 은 코드 상수)']
	},
	{
		title: '윈도우즈 패치 현황 (상세 팝업 포함)',
		info: [
			['메뉴', '보고서 > 윈도우즈 패치 현황'],
			['주소', 'AS-IS `zabbix.php?action=windows`, 팝업 `popup.windows`\nTO-BE `zabbix.php?action=winpatch.list`, 팝업 `winpatch.detail`'],
			['하는 일', '수집월을 골라 윈도우 서버별 설치 패치 목록 유무를 보여 주고, [상세보기] 로 패치 표(Caption ~ ServicePackInEffect)를 띄운다. HotFix ID 필터.'],
			['데이터', '패치 목록 파일을 읽는 아이템(`vfs.file.contents[...Win_Update_All.txt]`)의 이력. 대상은 인벤토리 OS 에 windows 가 있는 호스트'],
			['내보내기', 'CSV, Excel'],
			['권한', '로그인 사용자(게스트 제외)']
		],
		map: [
			['`CControllerWindows.php`, 트레잇 `CHyundaiWindows.php`, `CDataItems.php`', '목록 컨트롤러, 이력 조회', '`actions/reports/winpatch/WinPatchList.php`, `includes/WinPatchService.php`'],
			['`CControllerPopupWindows.php`, 뷰 `popup.windows.php`', '상세 팝업', '`actions/reports/winpatch/WinPatchDetail.php`, `views/reports/winpatch.detail.php`'],
			['뷰 `report/windows`, 규칙 `windows.json`', '목록 화면', '`views/reports/winpatch.list.php`, `views/js/reports/winpatch.list.js.php`'],
			['`CControllerWindowsCSV` (미수령)', 'CSV', '공용 내보내기, 액션 `winpatch.export`'],
			['`CHyundaiKey.php` 의 `patchFile()`', '아이템 키', '`conf/winpatch.conf.php` 의 `item_key`'],
			['`CControllerWindowsAll.php`, `CControllerPopupWindowsAll.php`, `popup.windows.all.php`', '"임시 라우터" 전체 보기', '옮기지 않음']
		],
		changes: [
			['값 읽기', '`history_str/text` 직접 SQL, 기간 조건 없이 이력 전부', '목록은 쿼리 한 번으로 유무 확인, 상세는 `history.get` API 1건'],
			['기간', '고른 날짜부터 말일 23:59:59 직전', '고른 날짜부터 말일 끝까지'],
			['상세 표 나누기', '빈 열이 있으면 값이 앞으로 당겨짐', '제목 줄의 열 위치로 자름'],
			['팝업 호출', 'itemid 를 주소로 받아 SQL 에 이어 붙임', 'hostid, 월만 받고 서버에서 아이템을 다시 찾음'],
			['값 없음 표시', '빨간 "없음" + 말풍선', '같음'],
			['상세 정렬', 'InstalledOn 글자 순', '날짜 순']
		],
		conf: ['`conf/winpatch.conf.php` (아이템 키, 상세 표 열 이름)', '`conf/itsm.conf.php` (Description)']
	},
	{
		title: 'CPU/Memory 전체 사용률 추출',
		info: [
			['메뉴', '보고서 > CPU/Memory 전체 사용률 추출 (5버전 제목 "CPU/Mem 사용률 추출")'],
			['주소', 'AS-IS `zabbix.php?action=perf.analysis.view`\nTO-BE `zabbix.php?action=usageexport.list`, 내보내기 `usageexport.export`'],
			['하는 일', '그룹/호스트, 항목(CPU+메모리 / CPU / 메모리), 시간(전체 / 업무시간), 기간을 골라 수집 값 원본을 CSV 로 받는다. 100만 줄이 넘으면 나눠서 zip.'],
			['데이터', 'AS-IS 따로 만든 복사 표 `cpumemdetails` 등 (채우는 배치 미확인)\nTO-BE Zabbix 표준 `history`, `history_uint`'],
			['파일 모양', '`host,item,clock,value`, 필요할 때만 따옴표, BOM 없음, 시각은 DB 시간대. 파일명 `export_날짜시각00.csv` (5버전과 같음)'],
			['권한', 'AS-IS 검사 없음 → TO-BE 로그인 사용자(게스트 제외), 볼 수 있는 호스트만. 비활성 호스트 제외']
		],
		map: [
			['`CControllerPerf.php`, `CControllerPerfAnalysis.php`', '필터 저장 (조회 코드 없음)', '`actions/reports/usageexport/UsageExportList.php`'],
			['뷰 `monitoring.perf.view.php`', '줄 수 어림, SQL 생성, 셸 호출, 파일 목록, iframe 내려받기', '`includes/UsageExportService.php`, `views/reports/usageexport.list.php`'],
			['`/usr/share/zabbix/export_csv.sh`', '`psql \\COPY ... TO PROGRAM split -l 1000000` 로 CSV 파일 생성', '`views/export/layout.stream.php` (DB 에서 읽는 대로 브라우저로 흘려보냄), `includes/export/ZipStreamWriter.php` (나눌 때 zip)'],
			['`/usr/share/zabbix/delete_file.sh`', '내보내기 폴더의 예전 파일 삭제', '필요 없음 (서버에 파일을 남기지 않음)'],
			['`popup.perf.analysis` (미수령)', '1000만 줄 초과 안내 창', '화면 안내 줄'],
			['뷰 안 아이템 키 (113~120행)', 'CPU/메모리 키', '`conf/usageexport.conf.php`']
		],
		changes: [
			['파일 만들기', '웹에서 셸 스크립트 실행 + 서버 폴더에 파일 + iframe', 'PHP 스트리밍. 셸 실행/임시 파일 없음'],
			['값 출처', '복사 표 (배치 필요)', '표준 이력 표 (배치 불필요)'],
			['메모리', '`memory_limit` 6144M 로 올림', '20만 줄씩 나눠 읽고 바로 내보냄'],
			['줄 수 한도', '어림 (기간/180 × 아이템 수) 1000만', '어림으로 안내 + [CSV 내보내기] 때 실제 줄 수(COUNT)로 1000만 확인'],
			['나누기', '`split -l 1000000`, 첫 파일에만 제목', '같음 (100만 줄, 첫 파일만 제목, zip 하나로)'],
			['최대 기간', '안내문만 "전일 ~ 3개월"', '93일 초과면 막음'],
			['미리보기', '없음', '100줄 미리보기']
		],
		conf: ['`conf/usageexport.conf.php` (키, 최대 기간, 한도, 나누기, 업무시간)']
	},
	{
		title: '장기 미접속 계정 현황',
		info: [
			['메뉴', '유저 > 장기 미접속 계정 현황 (5버전은 관리 > 유저 아래)'],
			['주소', 'AS-IS `zabbix.php?action=user.unconnect`\nTO-BE `zabbix.php?action=userunconnect.list`'],
			['하는 일', '60일 동안 접속하지 않은 계정을 보여 준다. 유저 그룹, 유저 종류 필터.'],
			['데이터', '`sessions`(마지막 접속), `auditlog`(계정 생성 기록), API `user.get`'],
			['내보내기', '없음'],
			['권한', 'AS-IS Super admin → TO-BE "유저 > 유저" 화면 권한']
		],
		map: [
			['`CControllerUserunconnect.php`', '컨트롤러', '`actions/users/userunconnect/UserUnconnectList.php`'],
			['뷰 `administration.user.unconnect.php`', '화면', '`views/users/userunconnect.list.php`']
		],
		changes: [
			['기준 값', '쿼리에 `60 day`, `userid != 1` 고정', '`conf/userunconnect.conf.php`'],
			['생성일 판단', '60일보다 전에 만든 기록이 있어야 표시 (이름으로 찾음)', '최근 60일 안에 만든 기록만 제외 (ID 로 찾음). 6.0 업그레이드 때 감사 로그가 없어지기 때문 (사용자 결정)'],
			['DB 구조', '`users.alias`, `users.type`', '`users.username`, 역할의 `type` (7.0 구조)'],
			['유저 수 제한', '정렬 전에 잘라 정렬이 틀릴 수 있음', '모두 읽고 정렬 후 페이징']
		],
		conf: ['`conf/userunconnect.conf.php` (기준 일수, 생성일 판단, 제외 계정)']
	}
];

// ─────────────────────────────────────────────────────────────────────────────
const body = [];

// 표지
body.push(
	new Paragraph({children: [], spacing: {before: 2400}}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: 'Zabbix 5 → 7.0.26 커스텀 화면 이관', font: FONT, size: 48, bold: true})]}),
	new Paragraph({alignment: AlignmentType.CENTER, spacing: {before: 200}, children: [new TextRun({text: '화면별 소스 · 설정 파일 정리 (AS-IS / TO-BE)', font: FONT, size: 32})]}),
	new Paragraph({children: [], spacing: {before: 1600}}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: '모듈: DMove Custom (dmove) 1.3.0', font: FONT, size: 22})]}),
	new Paragraph({alignment: AlignmentType.CENTER, children: [new TextRun({text: '작성일: 2026-12-02', font: FONT, size: 22})]}),
	BREAK(),
	new Paragraph({children: [new TextRun({text: '목차', font: FONT, size: 28, bold: true})], spacing: {after: 120}}),
	new TableOfContents('목차', {hyperlink: true, headingStyleRange: '1-2'}),
	P('목차가 비어 보이면 Word 에서 목차를 클릭하고 [필드 업데이트] 를 누릅니다.', {color: '808080', size: 16}),
	BREAK()
);

// 1. 개요
body.push(
	H1('1. 개요'),
	H2('1.1 목적과 범위'),
	P('Zabbix 5 에서 코어 파일을 직접 고쳐 만든 커스텀 화면들을 Zabbix 7.0.26 의 모듈 구조(`ui/modules/dmove`)로 옮겼다. 이 문서는 화면마다 5버전(AS-IS) 의 어떤 파일이 7버전(TO-BE) 의 어떤 파일이 되었는지, 무엇이 바뀌었는지, 설정 파일은 각각 무엇을 뜻하는지를 정리한다.'),
	B('이관 원칙: 데이터 설계와 의미(키, 저장 규칙, 출처, 대상 범위, 아이템 키, 숫자 정의, 파일 모양)는 5버전 그대로. 5버전의 명백한 오류는 고친다.'),
	B('코어 파일은 덮어쓰지 않는다. 로그인 추가 인증처럼 모듈로 할 수 없는 곳만 최소 패치(2개 파일)하고 기록한다.'),
	B('"(미수령)" 은 5버전 소스를 받지 못해 화면 기록과 다른 파일로 동작을 확인한 것이다.'),
	H2('1.2 구조 변화 요약'),
	table(['구분', 'AS-IS (Zabbix 5)', 'TO-BE (Zabbix 7.0.26)'], [
		['화면 등록', '코어 `routing.php` 에 액션을 직접 추가', '`manifest.json` 의 `actions`'],
		['메뉴', '코어 `menu.inc.php`, `CMenu.php` 를 덮어씀', '`Module.php` 의 `init()` 에서 메뉴 추가'],
		['배포', '`patch.sh` 가 코어 파일을 백업 후 복사', '`ui/modules/dmove` 폴더 복사 → 관리 > 일반 > 모듈에서 활성화. 코어 패치 2개 파일'],
		['공통 로직', '`CHyundai*` 트레잇/클래스 (컨트롤러에 섞여 있음)', '`includes/*Service.php`, `*Repository.php` (화면과 분리)'],
		['열/규칙', '`autoever/conf/rules/*.json` 규칙 파일', '뷰 코드에 직접'],
		['고객 값', '소스에 하드코딩 (태그, 아이템 키, ITSM 표, 기준값)', '`conf/*.php` 설정 파일'],
		['스타일', '코어 `blue-theme.css` 를 직접 수정', '`assets/css/dmove.css` (코어 테마는 그대로)'],
		['내보내기', '화면마다 CSV 컨트롤러', '공용 부품 `includes/export/*` (CSV, Excel)'],
		['데이터', '요약표 `extends_trends_day`, 복사 표 `cpumemdetails`, DB 뷰 `swinventory`', 'Zabbix 표준 표와 API 직접 (`extends_agent` 와 ITSM 표만 비표준)'],
		['입력', '`getRequest()` 검증 없이', '`checkInput()` 규칙 검증'],
		['권한', '대부분 무조건 허용', '역할(메뉴 권한) 기반, 게스트 차단, API 가 호스트 권한 적용'],
		['SQL', '요청값을 SQL 에 이어 붙임', 'API 우선. 직접 SQL 은 `zbx_dbstr()`, `dbConditionId()` 로 감쌈'],
		['문구', '한국어 고정', '영어로 쓰고 `Lang::t()` + `lang/ko.php` 로 한국어 표시']
	], [2, 5, 6]),
	GAP(),
	H2('1.3 화면 목록'),
	table(['메뉴', '화면', 'AS-IS 액션', 'TO-BE 액션', '비고'], [
		['인벤토리', 'SW 인벤토리', '`swinventories`', '`swinventory.list` (+ `.export`, `.agent`, `.agent.save`)', 'Agent 입력 창 포함'],
		['보고서', '서버 시간 확인', '`uptime.view`', '`uptime.list`', ''],
		['보고서', '저사용 서버 사용현황', '`lowserver`', '`lowserver.list` (+ `.export`)', '[기준설정] `serverusage.threshold`'],
		['보고서', '고사용 서버 사용현황', '`highserver`', '`highserver.list` (+ `.export`)', '판정 "그리고" 가정'],
		['보고서', '성능 데이터 추세 분석', '`data.analysis`', '`perftrend.list` (+ `.graph`, `.export`)', ''],
		['보고서', '일일점검', '`daily`', '`dailycheck.list` (+ `.top`)', 'Top 10 팝업'],
		['보고서', 'Peak 이벤트 분석', '`peak_event.php`', '`peakevent.list` (+ `.export`)', ''],
		['보고서', '윈도우즈 패치 현황', '`windows`', '`winpatch.list` (+ `.export`, `.detail`)', '상세 팝업'],
		['보고서', 'CPU/Memory 전체 사용률 추출', '`perf.analysis.view`', '`usageexport.list` (+ `.export`)', ''],
		['유저', '장기 미접속 계정 현황', '`user.unconnect`', '`userunconnect.list`', ''],
		['(로그인)', '로그인 OTP / MPASS', '코어 `index.php` 등 수정', '코어 패치 2곳 + `includes/LoginAuth*.php`', '5장'],
		['(사이드바)', 'Agent 설치파일 / 사용자매뉴얼 링크', '`menu.inc.php`', '`Module.php` + `conf/sidebar.conf.php`', '5장']
	], [1.3, 2.6, 2.2, 4, 2.2]),
	BREAK()
);

// 2. 모듈 폴더 구조
body.push(
	H1('2. TO-BE 모듈 폴더 구조'),
	P('모든 파일은 `ui/modules/dmove/` 아래에 있다. Zabbix 7 모듈은 액션 하나가 "컨트롤러(actions) → 뷰(views) → 레이아웃" 순으로 처리된다.'),
	table(['폴더 / 파일', '역할'], [
		['`manifest.json`', '모듈 정보와 액션 등록 (액션 이름 → 컨트롤러, 뷰, 레이아웃), CSS 등록'],
		['`Module.php`', '메뉴 추가 (인벤토리 / 보고서 / 유저), 사이드바 아래 링크'],
		['`actions/`', '컨트롤러. 입력 검증(`checkInput`), 권한(`checkPermissions`), 데이터 준비. 화면별 폴더'],
		['`views/`', '화면 출력. `views/js/` 는 화면 전용 스크립트, `views/export/` 는 파일 내려받기 레이아웃'],
		['`includes/`', '데이터 처리 부품. 화면과 내보내기가 같은 로직을 쓰도록 분리'],
		['`includes/export/`', 'CSV / Excel / zip 만들기, 내보내기 버튼'],
		['`includes/filter/HostFilter.php`', '호스트 그룹 / 호스트 필터 (저장, API 조건, 화면 두 줄)'],
		['`conf/`', '설정 파일 (3장)'],
		['`lang/ko.php`, `includes/Lang.php`', '한국어 문구'],
		['`assets/css/dmove.css`', '모듈 화면 모양, 성능 추세 다크 테마, 로고 크기'],
		['`assets/js/login.js`', '로그인 화면 스크립트 (MPASS 대기)'],
		['`sql/extends_agent.sql`', 'Agent 상태 표 생성 SQL (자동 생성이 안 될 때 수동 실행용)'],
		['`template/`', '새 화면을 만들 때 복사해 쓰는 견본 (운영에는 쓰지 않음)']
	], [3, 8]),
	BREAK()
);

// 3. 설정 파일
body.push(
	H1('3. 설정 파일'),
	P('설정 파일은 모두 PHP 배열을 돌려주는 파일이다(`return [ ... ];`). 값을 바꾸면 바로 반영된다. 값에 영문자/숫자/밑줄만 허용하는 항목(표 이름 등)은 그 밖의 글자가 있으면 무시하고 "미설정" 으로 처리한다.'),
	table(['파일', '쓰는 화면', '값', '뜻 (기본값)'], [
		['`conf/itsm.conf.php`', 'SW 인벤토리, 저사용/고사용, Top 10, 윈도우즈 패치 (Description)', '`schema`, `table`', 'ITSM 서버 목록 표의 스키마와 이름. 읽는 열 `id, ci_name, ip_address, description`. 비우면 ITSM 미연동 (현재 비어 있음, 고객 서버에서 채움). Zabbix DB 계정에 SELECT 권한 필요'],
		['`conf/swinventory.conf.php`', 'SW 인벤토리', '`agent_table_schema`, `agent_table`', 'Agent 상태 표 위치. 기본 스키마 비움(기본 search_path), 표 `extends_agent`'],
		['`conf/serverusage.conf.php`', '저사용, 고사용, 일일점검 Top 10', '`cpu_item_keys`', 'CPU 사용률 아이템 키. `exact`(정확히 같음): 리눅스 `100-system.cpu.util[all,idle,avg1]`, 윈도우 `system.cpu.util`. `prefix`(시작): 유닉스 `system.run[cat /zabbix/script/res_vmstat.log|awk`'],
		['', '일일점검 Memory Top 10', '`memory_item_keys`', '메모리 사용률 키. 윈도우 `vm.memory.size[pused]`, 유닉스 `system.run[/zabbix/shells/MEM_COMP.sh]`'],
		['', '저사용, 고사용', '`thresholds`', '기준 기본값: 저사용 평균 30 / Peak 70 (이하), 고사용 평균 50 / Peak 70 (이상). 사용자가 [기준설정] 으로 저장하면 그 값이 우선'],
		['', '저사용, 고사용', '`business_hours`, `business_days`, `business_peak_whole_day`, `max_period_days`', '업무시간 [9, 18] (끝 시 미포함), 업무일 월~금, 업무시간 Peak 를 하루 전체 최대로(true), 최대 조회 기간 366일'],
		['`conf/dailycheck.conf.php`', '일일점검', '`tag_name`, `tag_values`', '점검 항목을 구분하는 트리거 태그. 이름 `REPORTS`, 값 OS_REBOOT / PROC_DOWN / DISK_USAGE / FS_DIFF / CPU_DIFF / PAGING_SPACE / HA_SOLUTION'],
		['`conf/winpatch.conf.php`', '윈도우즈 패치', '`item_key`, `columns`', '패치 목록 파일 아이템 키 `vfs.file.contents[C:\\Program Files\\zabbix\\script\\Result\\Win_Update_All.txt,ANSI]`, 상세 표 열 이름 10개'],
		['`conf/usageexport.conf.php`', 'CPU/Memory 사용률 추출', '`cpu_item_keys`, `memory_item_keys`', '이 화면 전용 키 (5버전 `monitoring.perf.view.php` 값). CPU `system.cpu.util`, `100-system.cpu.util[all,idle,avg1]` / 메모리 `vm.memory.size[pused]`, `system.run[/zabbix/script/MEMORY_USAGE.sh]`'],
		['', '', '`max_period_days`, `assumed_interval`, `max_rows`, `split_rows`, `business_hours`', '최대 93일, 줄 수 어림 간격 180초, 한도 1000만 줄, 파일 하나 100만 줄, 업무시간 [9, 18] (DB 시간대)'],
		['`conf/perftrend.conf.php`', '성능 데이터 추세 분석', '`max_csv_rows`', 'CSV 줄 수 한도 100만'],
		['`conf/userunconnect.conf.php`', '장기 미접속 계정', '`inactive_days`, `created_check`, `exclude_userids`', '미접속 기준 60일, 생성일 판단 `exclude_recent`(최근 생성 기록만 제외) / `required`(5버전 방식) / `none`, 제외 계정 [1]'],
		['`conf/sidebar.conf.php`', '사이드바 아래 메뉴', '`links`, `remove_core`', '추가 링크: Agent 설치파일(`agent/agent.zip`), 사용자매뉴얼(`user_manual.zip`). 뺄 코어 메뉴: Support, Integrations, Help'],
		['`conf/login.conf.php` (git 제외, 견본 `login.conf.example.php`)', '로그인', '`enabled` 외', 'OTP/MPASS 켜기, 인증 서버 주소(`otp_url`, `mpass_auth_url`, `mpass_conf_url`), `company_code`, `asstsq`, `host_ip`, `ssl_verify`(인증서 확인, false = 5버전처럼 안 함), `ca_file`, 제한 시간, `mpass_wait` 30초, `log_path`, 로그인 화면 `logo`, `license_url`. 파일이 없으면 기본 로그인'],
		['`ui/local/conf/brand.conf.php` (코어 기능, 견본 `brand.conf.example.php`)', '로그인 / 사이드바 로고', '`BRAND_LOGO` 등', '로고 이미지 경로. 있으면 코어가 "브랜드 변경" 상태가 되어 Support 링크와 문서 도움말 링크가 숨겨짐. 크기는 `dmove.css` 에서 조절']
	], [3.2, 2.6, 2.6, 6.6]),
	BREAK()
);

// 4. 화면별
body.push(H1('4. 화면별 AS-IS / TO-BE'));
screens.forEach((s, idx) => {
	body.push(
		H2(`4.${idx + 1} ${s.title}`),
		table(['항목', '내용'], s.info, [2, 11]),
		H3('파일 대응 (AS-IS → TO-BE)'),
		P(`TO-BE 경로는 \`${M}\` 기준이다.`, {size: 16, color: '595959'}),
		table(['AS-IS 파일 (Zabbix 5)', '역할', 'TO-BE 파일 (Zabbix 7)'], s.map, [5, 3.2, 6]),
		H3('바뀐 점'),
		table(['항목', 'AS-IS', 'TO-BE'], s.changes, [2.5, 5, 5.5]),
		P('설정: ' + s.conf.join(', ')),
		BREAK()
	);
});

// 5. 로그인, 로고, 사이드바
body.push(
	H1('5. 로그인 / 로고 / 사이드바'),
	H2('5.1 로그인 추가 인증 (OTP, MPASS)'),
	P('로그인 전에는 모듈이 로드되지 않아 모듈만으로는 만들 수 없다. 코어 파일 2개에 짧은 패치(`DMOVE-PATCH`)를 넣고, 실제 로직은 모듈 파일에 둔다. `login.conf.php` 가 없거나 `enabled=false` 면 Zabbix 기본 로그인 그대로다.'),
	table(['AS-IS 파일 (Zabbix 5)', '역할', 'TO-BE 파일 (Zabbix 7)'], [
		['코어 `CWebUser.php` 수정 (`OTPCheck`, `fidoCertReq`, `fidoCertResult`)', 'OTP 확인, MPASS 요청/결과 (인증 서버 호출)', '`includes/LoginAuth.php`'],
		['코어 `index.php` 수정', '로그인 처리', '코어 `ui/index.php` 패치 3곳 (입력값, MPASS 요청 처리, OTP 확인)'],
		['코어 `general.login.php` 수정', '로그인 화면 (OTP 칸, MPASS 체크)', '코어 `ui/include/views/general.login.php` 패치 6곳 + `includes/LoginAuthView.php`'],
		['`index_hidfrm.php`, `js/loginzbx.js`, `mpass_result.php`', 'MPASS 대기 창, 5초마다 결과 확인', '`assets/js/login.js` (index.php 에 JSON 요청)'],
		['소스 안 상수 `OTP_*`, `MPASS_*`', '인증 서버 주소, 회사 코드 등', '`conf/login.conf.php`'],
		['`assets/img/esm-logo.png`, `/zabbix/license.htm`', '로그인 화면 로고 아래 그림, [License] 링크', '`login.conf.php` 의 `logo`, `license_url`']
	], [5, 3.2, 6]),
	GAP(),
	table(['항목', 'AS-IS', 'TO-BE'], [
		['인증 서버와 주고받는 값', 'OTP: `CompanyCode, ID, OTP, IP, asstsq, sysIP` → "0" 성공\nMPASS: `uid, aip, type(A/C), cid, asstsq` → "1:cid", 결과 `uid, fid` → "S" 승인', '같음 (30초 대기, 5초 간격, 화면 문구 같음)'],
		['확인 순서', 'OTP 를 먼저, 비밀번호는 나중에', '비밀번호가 맞을 때만 인증 서버 호출'],
		['MPASS 중 비밀번호', '5초마다, 승인 뒤 한 번 더 전송', '처음 한 번만. 세션을 "확인 필요" 상태로 두었다가 승인되면 "활성"'],
		['OTP 응답 비교', '`== 0` 이라 빈 응답(서버 장애)도 성공', '정확히 "0" 일 때만'],
		['HTTPS 인증서', '확인 안 함', '확인 (`ssl_verify=false` 로 5버전처럼 끌 수 있음)'],
		['인증 서버 무응답', '제한 시간 없음', '연결 5초 / 응답 10초 지나면 실패 (로그인 막음)'],
		['로그', 'OTP 번호까지 기록', '아이디, IP, 응답만 (`/var/log/zabbix/log/OTP_날짜.log`)'],
		['Zabbix MFA (7.0 신기능)', '해당 없음 (5.0 에 없음)', 'OTP 로그인은 MFA 도 거침. MPASS 는 MFA 사용자 거절']
	], [2.5, 5, 5.5]),
	H2('5.2 로고'),
	table(['항목', 'AS-IS', 'TO-BE'], [
		['로고 바꾸기', '코어 이미지/CSS 파일을 직접 교체', '코어 기능 `ui/local/conf/brand.conf.php` (`BRAND_LOGO`, `BRAND_LOGO_SIDEBAR`, `BRAND_LOGO_SIDEBAR_COMPACT`). 이미지는 `assets/img/` 에'],
		['크기', '-', '`assets/css/dmove.css` 의 `width` 값 (로그인 114, 사이드바 91, 접은 사이드바 24 px)'],
		['로그인 화면 CSS', '-', '로그인 전에는 모듈 CSS 가 로드되지 않아 `general.login.php` 패치에서 `dmove.css` 를 직접 붙임']
	], [2.5, 5, 5.5]),
	H2('5.3 사이드바 아래 메뉴'),
	table(['항목', 'AS-IS', 'TO-BE'], [
		['파일', '코어 `menu.inc.php` 의 `_getUserMenu()` 수정', '`Module.php` 의 `addSidebarLinks()` + `conf/sidebar.conf.php`'],
		['내용', 'Support, Share 대신 "Agent 설치파일", Help 대신 "사용자매뉴얼"', '같음 (Support, Integrations, Help 를 빼고 두 링크 추가). zip 파일은 웹 폴더에 복사'],
		['메뉴 아이콘', '`icon_manual_a/b/c.png`', '코어 아이콘 (`ZBX_ICON_SUPPORT`, `ZBX_ICON_HELP_CIRCLED`)']
	], [2.5, 5, 5.5]),
	BREAK()
);

// 6. 코어 패치
body.push(
	H1('6. 코어 파일 수정 목록'),
	P('7버전에서 고친 코어 파일은 아래 2개뿐이다. 모든 수정은 `// DMOVE-PATCH BEGIN` ~ `// DMOVE-PATCH END` 로 표시했고, 자세한 위치는 `docs/CORE_PATCHES.md` 에 있다. Zabbix 를 업그레이드하면 이 2개 파일에 패치를 다시 넣는다.'),
	table(['코어 파일', '수정 곳', '내용'], [
		['`ui/index.php`', '3곳', '입력값 `otp`, `dmove_mpass` 추가 / MPASS 요청·결과·취소를 `LoginAuth::handleMpass()` 로 / 비밀번호 로그인 성공 뒤 `LoginAuth::verifyOtpOrLogout()`'],
		['`ui/include/views/general.login.php`', '6곳', '`LoginAuthView` 불러오기 / 로고 아래 그림 / OTP 칸과 MPASS 체크 (켜졌을 때 "30일 기억" 대신) / [License] 링크 / MPASS 대기 창과 스크립트 / `dmove.css` 직접 연결(로고 크기)']
	], [3.5, 1.2, 9]),
	P('5버전에서 덮어썼던 코어 파일(`routing.php`, `menu.inc.php`, `CMenu.php`, `blue-theme.css`, `CWebUser.php`, `jsLoader.php`, `CDateChoice.php`, `class.calendar2.js` 등)은 7버전에서 고치지 않는다.'),
	BREAK()
);

// 7. 공통 부품
body.push(
	H1('7. 공통 부품 (includes)'),
	table(['TO-BE 파일', '역할', '쓰는 화면', 'AS-IS 대응'], [
		['`includes/ItsmRepository.php`', 'ITSM 목록 조회, 호스트명 → Description', 'SW 인벤토리, 저사용/고사용, Top 10, 패치', '`CHyundaiItms.php`'],
		['`includes/HostHelper.php`', '대표 IP 고르기 (`mainIp()`)', '거의 전부', '화면마다 따로, `host_ipAddress()`'],
		['`includes/filter/HostFilter.php`', '호스트 그룹/호스트 필터', '대부분 목록 화면', '`CHyundaiFilter.php`'],
		['`includes/ServerUsageService.php`', 'CPU/메모리 아이템 찾기, trends 집계', '저사용, 고사용, Top 10, 사용률 추출(아이템 찾기)', '`CHyundaiCPU.php`, `CHyundaiMemory.php`, `CHyundaiLowserver.php`'],
		['`includes/ServerUsageThresholds.php`', '[기준설정] 값 읽기/저장 (프로파일)', '저사용, 고사용', '`CControllerPopupLowserver`'],
		['`includes/UsageCache.php`', '집계 결과 5분 저장', '저사용, 고사용, Top 10', '요약표 `extends_trends_day`'],
		['`includes/export/ExportTrait.php`, `ExportButtons.php`, `ExportFormat.php`, `CsvWriter.php`, `XlsxWriter.php`, `ZipWriter.php`', 'CSV/Excel 버튼과 파일 만들기', '내보내기가 있는 화면', '화면별 `*CSV` 컨트롤러'],
		['`includes/export/ZipStreamWriter.php`, `views/export/layout.stream.php`', '큰 CSV 를 흘려보내기, 나눠서 zip', '사용률 추출', '`export_csv.sh`'],
		['`includes/Lang.php`, `lang/ko.php`', '다국어 문구', '전부', '한국어 고정 문구']
	], [4, 3.5, 3.5, 3.5]),
	BREAK()
);

// 8. 이관하지 않은 것, 확인 사항
body.push(
	H1('8. 이관하지 않은 것 / 고객 환경 확인 사항'),
	H2('8.1 이관하지 않은 것'),
	table(['AS-IS', '내용', '이유'], [
		['`windowsall`, `popup.windows.all`', '윈도우 패치 "임시 라우터" 전체 보기', '필요한지 확인 필요'],
		['`hostbox`, `hostesxi`', '호스트 박스, ESXi 화면', '컨트롤러 미수령, 필요한지 확인 필요'],
		['`uptime.view.refresh`', '서버 시간 확인 자동 새로 고침', '미수령'],
		['`swinventory.sql` (DB 뷰), `extends_trends_day`, `cpumemdetails`', '5버전 전용 DB 뷰/표', '7버전은 표준 표를 직접 읽음. 배치/뷰 관리 불필요']
	], [4, 5, 5]),
	H2('8.2 고객 서버에서 채우거나 확인할 것'),
	B('`conf/itsm.conf.php`: ITSM 스키마와 표 이름 (`\\dt *.itsm_info` 로 확인). 비어 있으면 SW 인벤토리가 빈 목록이다.'),
	B('`extends_agent` 표 이름 철자와 위치 (5버전 DB 를 올렸으면 이미 있음).'),
	B('`conf/login.conf.php`: 5버전 `OTP_*`, `MPASS_*` 상수 값. 7버전 서버 IP 가 바뀌면 인증 서버 허용 목록 확인. HTTPS 인증서 확인(`curl -v <주소>`).'),
	B('사이드바 zip 2개(`agent/agent.zip`, `user_manual.zip`)를 웹 폴더에 복사.'),
	B('고사용 판정 "그리고/또는", 저사용 문구 "이하/미만" 고객 확인.'),
	B('이력 보관 기간: 사용률 추출과 장기 미접속(감사 로그) 결과에 영향.')
);

const doc = new Document({
	creator: 'DMove',
	title: 'Zabbix 5 → 7.0.26 커스텀 화면 이관 산출물',
	styles: {
		default: {document: {run: {font: FONT, size: 18}}},
		paragraphStyles: [
			{id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 30, bold: true, color: '1F3864'},
				paragraph: {spacing: {before: 240, after: 160}, keepNext: true, outlineLevel: 0}},
			{id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 24, bold: true, color: '2F5496'},
				paragraph: {spacing: {before: 200, after: 120}, keepNext: true, outlineLevel: 1}},
			{id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
				run: {font: FONT, size: 20, bold: true, color: '404040'},
				paragraph: {spacing: {before: 160, after: 80}, keepNext: true, outlineLevel: 2}}
		]
	},
	numbering: {config: [{reference: 'bul', levels: [{level: 0, format: LevelFormat.BULLET, text: '•',
		alignment: AlignmentType.LEFT, style: {paragraph: {indent: {left: 500, hanging: 260}}}}]}]},
	sections: [{
		properties: {page: {
			size: {width: 11906, height: 16838, orientation: PageOrientation.LANDSCAPE},
			margin: {top: 900, bottom: 900, left: 1000, right: 1000}
		}},
		headers: {default: new Header({children: [new Paragraph({alignment: AlignmentType.RIGHT,
			children: [new TextRun({text: 'Zabbix 5 → 7.0.26 이관 산출물', font: FONT, size: 14, color: '808080'})]})]})},
		footers: {default: new Footer({children: [new Paragraph({alignment: AlignmentType.CENTER,
			children: [new TextRun({children: [PageNumber.CURRENT], font: FONT, size: 16})]})]})},
		children: body
	}]
});

Packer.toBuffer(doc).then(buf => {
	fs.writeFileSync(process.argv[2], buf);
	console.log('written', buf.length);
});
