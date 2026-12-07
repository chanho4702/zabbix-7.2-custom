<?php
/**
 * 엑셀 → 대상 목록, 스크립트 실행, 판정, 결과 엑셀 만들기.
 */

namespace Modules\AgentConf\Lib;

use API;
use CWebUser;
use CZabbixServer;

class AgentConfService {

	const OS_LIST = ['linux' => 'Linux', 'aix' => 'AIX', 'windows' => 'Windows'];

	private $conf;

	public function __construct(array $conf) {
		$this->conf = $conf;
	}

	/**
	 * 설정 파일을 읽는다. 예전 설정 파일에 없는 항목(재기동 등)은 기본값으로 채운다 (업데이트 때 설정 파일을 그대로 둬도 동작).
	 */
	public static function loadConfig(): array {
		$conf = require dirname(__DIR__).'/conf/agentconf.conf.php';
		$defaults = [
			'restart' => [
				'delay' => ['linux' => 45, 'aix' => 45, 'windows' => 30],
				'verify_retry' => 4,
				'verify_interval' => 20,
				'max_pending' => 5,
				'stop_after_fail' => 2,
				'fail_patterns' => [
					'/Failed to/i', '/Interactive authentication required/i', '/Access denied/i', '/Access is denied/i',
					'/Permission denied/i', '/command not found/i', '/No such file or directory/i', '/not recognized/i',
					'/cannot find/i', '/ERROR:/i', '/액세스가 거부/u', '/오류:/u', '/찾을 수 없/u'
				]
			]
		];

		if (!isset($conf['restart']) || !is_array($conf['restart'])) {
			$conf['restart'] = $defaults['restart'];
		}
		else {
			$conf['restart'] += $defaults['restart'];
			$conf['restart']['delay'] = (array) $conf['restart']['delay'] + $defaults['restart']['delay'];
		}

		return $conf;
	}

	/**
	 * 시트 이름으로 OS 를 정한다. 못 정하면 ''.
	 */
	public function sheetOs(string $sheet): string {
		foreach ($this->conf['sheet_os'] as $os => $needle) {
			if (mb_stripos($sheet, $needle) !== false) {
				return $os;
			}
		}

		return '';
	}

	/**
	 * 엑셀에서 대상 목록을 읽는다.
	 *
	 * @return array [targets, sheets(요약), warnings]
	 */
	public function parseExcel(Xlsx $xlsx): array {
		$targets = [];
		$sheets = [];
		$warnings = [];

		foreach ($xlsx->getSheetNames() as $sheet) {
			$os = $this->sheetOs($sheet);
			if ($os === '') {
				$warnings[] = '시트 "'.$sheet.'" 는 OS(Linux/AIX/Windows)를 알 수 없어 건너뜁니다.';
				continue;
			}

			$rows = $xlsx->getRows($sheet);
			$cols = $this->findColumns($rows);
			// 필터로 가려진(숨긴) 행은 대상에서 뺀다. 엑셀에서 필터로 고른 행만 실행된다.
			$hidden = $xlsx->getHiddenRows($sheet);
			$count = 0;
			$skipped = 0;

			foreach ($rows as $r => $cells) {
				if ($r <= $cols['header_row']) {
					continue;
				}
				$name = trim($cells[$cols['name']] ?? '');
				if ($name === '') {
					continue;
				}
				if (isset($hidden[$r])) {
					$skipped++;
					continue;
				}
				$targets[] = [
					'key' => $sheet.'|'.$r,
					'sheet' => $sheet,
					'row' => $r,
					'os' => $os,
					'name' => $name,
					'iface' => trim($cells[$cols['iface']] ?? ''),
					'status' => trim($cells[$cols['status']] ?? ''),
					'hostid' => 0,
					'host' => '',
					'available' => 0,
					'zbx_ip' => ''
				];
				$count++;
			}

			$sheets[$sheet] = ['os' => $os, 'count' => $count, 'hidden' => $skipped] + $cols;
			if ($skipped > 0) {
				$warnings[] = '시트 "'.$sheet.'": 필터로 가려진 '.$skipped.'행은 제외했습니다.';
			}
		}

		return [$targets, $sheets, $warnings];
	}

	/**
	 * 머리글 줄(이름/인터페이스/상태/변경여부)을 찾는다. 못 찾으면 설정의 열 글자.
	 */
	public function findColumns(array $rows): array {
		$x = $this->conf['excel'];
		$cols = [
			'header_row' => 0,
			'name' => $x['name_col'],
			'iface' => $x['iface_col'],
			'status' => $x['status_col'],
			'result' => $x['result_col']
		];

		foreach (array_slice($rows, 0, 10, true) as $r => $cells) {
			$found = array_search($x['name_header'], array_map('trim', $cells), true);
			if ($found === false) {
				continue;
			}
			$cols['header_row'] = $r;
			$cols['name'] = $found;
			foreach (['iface', 'status', 'result'] as $k) {
				$c = array_search($x[$k.'_header'], array_map('trim', $cells), true);
				if ($c !== false) {
					$cols[$k] = $c;
				}
			}
			break;
		}

		return $cols;
	}

	/**
	 * 엑셀 이름을 Zabbix 호스트와 맞춘다. 호스트 이름(host) 먼저, 없으면 보이는 이름(name).
	 */
	public function matchHosts(array $targets): array {
		$names = array_values(array_unique(array_column($targets, 'name')));
		$by_host = [];
		$by_name = [];

		foreach (array_chunk($names, 500) as $chunk) {
			foreach (['host', 'name'] as $field) {
				$hosts = API::Host()->get([
					'output' => ['hostid', 'host', 'name', 'status', 'available'],
					'selectInterfaces' => ['ip', 'dns', 'port', 'type', 'main'],
					'filter' => [$field => $chunk]
				]);
				foreach ($hosts as $h) {
					if ($field === 'host') {
						$by_host[mb_strtolower($h['host'])] = $h;
					}
					else {
						$by_name[mb_strtolower($h['name'])] = $h;
					}
				}
			}
		}

		foreach ($targets as &$t) {
			$k = mb_strtolower($t['name']);
			$h = $by_host[$k] ?? $by_name[$k] ?? null;
			if ($h === null) {
				continue;
			}
			$t['hostid'] = (int) $h['hostid'];
			$t['host'] = $h['host'];
			$t['available'] = (int) $h['available'];
			foreach ($h['interfaces'] as $if) {
				// 에이전트(type 1) 기본 인터페이스
				if ($if['type'] == 1 && $if['main'] == 1) {
					$t['zbx_ip'] = ($if['ip'] !== '' ? $if['ip'] : $if['dns']).':'.$if['port'];
				}
			}
		}
		unset($t);

		return $targets;
	}

	/**
	 * 전역 스크립트 목록 [scriptid => script].
	 */
	public static function getScripts(): array {
		$scripts = API::Script()->get([
			'output' => ['scriptid', 'name', 'command', 'type', 'execute_on'],
			'preservekeys' => true
		]);
		uasort($scripts, function ($a, $b) {
			return (int) $a['scriptid'] <=> (int) $b['scriptid'];
		});

		return $scripts;
	}

	/**
	 * 스크립트 하나를 호스트에서 실행. [성공 여부, 출력 또는 오류].
	 */
	public static function execute(int $scriptid, int $hostid): array {
		global $ZBX_SERVER, $ZBX_SERVER_PORT;

		$server = new CZabbixServer($ZBX_SERVER, $ZBX_SERVER_PORT, ZBX_SCRIPT_TIMEOUT, ZBX_SOCKET_BYTES_LIMIT);
		$out = $server->executeScript($scriptid, $hostid, CWebUser::$data['sessionid']);

		if ($out === false) {
			$err = trim((string) $server->getError());
			if (stripos($err, 'Zabbix server') !== false
					&& (stripos($err, 'timeout') !== false || stripos($err, 'Cannot read the response') !== false)) {
				$err = '서버 응답 지연: '.$err;
			}
			elseif (stripos($err, 'Unsupported item key') !== false) {
				$err .= ' (에이전트 원격 명령 꺼짐: EnableRemoteCommands=1 또는 AllowKey=system.run[*] 필요)';
			}

			return [false, $err];
		}

		return [true, trim((string) $out)];
	}

	/**
	 * 출력에서 Server= / ServerActive= 줄을 찾아 새 IP 가 들어 있는지 본다.
	 *
	 * 리눅스 grep 출력:  Server=10.221.29.95,10.221.29.103
	 * 윈도우 sls 출력:   C:\Program Files\zabbix\conf\zabbix_agentd.conf:95:Server=10.221.29.95,10.221.29.103
	 * 주석(#Server=...) 줄은 보지 않는다.
	 *
	 * @return array [ok, 찾은 줄(변경된 값), 실패 사유]
	 */
	public static function judge(string $output, string $ip): array {
		$found = [];
		$missing = [];

		foreach (preg_split('/\r\n|\r|\n/', $output) as $line) {
			if (!preg_match('/^(?:.*:\d+:)?\s*(ServerActive|Server)\s*=\s*(.*?)\s*$/', $line, $m)) {
				continue;
			}
			$found[] = $m[1].'='.$m[2];

			$ips = [];
			foreach (explode(',', $m[2]) as $addr) {
				$addr = trim($addr);
				// 10.221.29.103:10051 → 10.221.29.103, [::1]:10051 → ::1
				if (preg_match('/^\[(.+)\](?::\d+)?$/', $addr, $mm)) {
					$addr = $mm[1];
				}
				elseif (substr_count($addr, ':') == 1) {
					$addr = explode(':', $addr)[0];
				}
				$ips[] = $addr;
			}

			if (!in_array($ip, $ips, true)) {
				$missing[] = $m[1];
			}
		}

		$value = implode(' / ', $found);

		if (!$found) {
			$short = mb_substr(preg_replace('/\s+/', ' ', $output), 0, 200);

			return [false, '', 'Server 설정 줄을 찾지 못함'.($short !== '' ? ' (출력: '.$short.')' : ' (출력 없음)')];
		}
		if ($missing) {
			return [false, $value, '미반영: '.implode(', ', array_unique($missing)).'에 '.$ip.' 없음'];
		}

		return [true, $value, ''];
	}

	/*
	 * ─── 단계별 실행 ───────────────────────────────────────────────────────────
	 *
	 * 호스트마다 상태를 두 가지로 따로 둔다.
	 *   설정 변경(cfg) : '' 미실행 / O / X           ← 적용·확인 스크립트 결과로 정함
	 *   재기동(rst)    : '' 미실행 / pending 요청됨(응답 확인 전) / unknown 요청됨(확인 방법 없음) / O / X
	 *                     ← 재기동 스크립트 결과와, 그 뒤 응답 확인 결과로 정함
	 *
	 * 실행할 때마다 기록(record) 한 줄을 남기고, 기록을 차례로 접어서(foldState) 현재 상태를 만든다.
	 * 기록의 cfg / rst 가 null 이면 그 상태는 바꾸지 않는다.
	 */

	const STEP_LABEL = [
		'apply' => '적용',
		'check' => '확인',
		'restart' => '재기동',
		'verify' => '재기동 응답 확인'
	];

	const RST_LABEL = [
		'' => '미실행',
		'pending' => '요청됨 (응답 확인 전)',
		'unknown' => '요청됨 (응답 확인 못 함)',
		'O' => 'O',
		'X' => 'X'
	];

	/**
	 * 기록 한 줄의 기본 모양.
	 */
	public static function makeRec(array $t, string $step, string $mode, int $scriptid, string $ip): array {
		return [
			'key' => $t['key'],
			'sheet' => $t['sheet'],
			'row' => $t['row'],
			'os' => $t['os'],
			'name' => $t['name'],
			'host' => $t['host'],
			'hostid' => $t['hostid'],
			'step' => $step,
			'mode' => $mode,
			'scriptid' => $scriptid,
			'ok' => false,
			'cfg' => null,
			'rst' => null,
			'reason' => '',
			'value' => '',
			'out' => '',
			'ip' => $ip,
			'clock' => time(),
			'user' => CWebUser::$data['alias'] ?? ''
		];
	}

	/**
	 * 실행 전 확인: 호스트가 Zabbix 에 있는지, (선택 시) 에이전트가 응답 없음으로 표시돼 있지 않은지.
	 *
	 * @return string|null  실행하면 안 되는 이유
	 */
	public static function precheck(array $t, bool $skip_unavailable): ?string {
		if (!$t['hostid']) {
			return 'Zabbix 에 호스트 없음';
		}

		// 서버의 trapper 를 붙잡지 않도록, Zabbix 가 이미 "응답 없음"으로 보는 에이전트는 실행하지 않는다.
		if ($skip_unavailable) {
			$host = API::Host()->get(['output' => ['available', 'error'], 'hostids' => $t['hostid']]);
			if ($host && $host[0]['available'] == HOST_AVAILABLE_FALSE) {
				return '실행 안 함: Zabbix 에서 에이전트 응답 없음'.($host[0]['error'] !== '' ? ' ('.$host[0]['error'].')' : '');
			}
		}

		return null;
	}

	/**
	 * 적용 스크립트 실행. 출력의 Server 줄로 설정 변경 O/X 를 정한다.
	 */
	public static function stepApply(array $t, int $scriptid, string $ip, string $mode): array {
		$rec = self::makeRec($t, 'apply', $mode, $scriptid, $ip);
		[$ok, $out] = self::execute($scriptid, $t['hostid']);
		$rec['out'] = $out;

		if (!$ok) {
			$rec['cfg'] = 'X';
			$rec['reason'] = '적용 실패: '.$out;

			return $rec;
		}

		[$jok, $value, $reason] = self::judge($out, $ip);
		$rec['ok'] = $jok;
		$rec['cfg'] = $jok ? 'O' : 'X';
		$rec['value'] = $value;
		$rec['reason'] = $reason;

		return $rec;
	}

	/**
	 * 확인 스크립트 실행. 설정 파일의 Server 줄로 설정 변경 O/X 를 정한다.
	 */
	public static function stepCheck(array $t, int $scriptid, string $ip, string $mode): array {
		$rec = self::makeRec($t, 'check', $mode, $scriptid, $ip);
		[$ok, $out] = self::execute($scriptid, $t['hostid']);
		$rec['out'] = $out;

		if (!$ok) {
			$rec['cfg'] = 'X';
			$rec['reason'] = '확인 실패: '.$out;

			return $rec;
		}

		[$jok, $value, $reason] = self::judge($out, $ip);
		$rec['ok'] = $jok;
		$rec['cfg'] = $jok ? 'O' : 'X';
		$rec['value'] = $value;
		$rec['reason'] = $reason;

		return $rec;
	}

	/**
	 * 재기동 요청.
	 *
	 * 설정 변경이 O 가 아닌 호스트는 재기동하지 않는다 (설정이 잘못된 채로 재시작하면 에이전트가 안 뜰 수 있다).
	 * 상태가 O 가 아니고 확인 스크립트가 있으면, 먼저 확인해서 O 일 때만 재기동한다.
	 *
	 * 결과
	 *   스크립트 오류 중 연결 끊김/시간 초과 → 재기동이 이미 진행됐을 수 있으므로 "요청됨" 으로 두고 응답 확인에 맡긴다.
	 *   그 밖의 오류, 또는 출력에 실패 문구(conf restart.fail_patterns) → X
	 *   그 밖 → "요청됨" (실제 재시작은 몇십 초 뒤라, 응답 확인으로 끝을 낸다)
	 *
	 * @return array  기록 목록
	 */
	public static function stepRestart(array $t, array $scripts, array $state, string $ip, string $mode,
			array $conf): array {
		$recs = [];

		if ($state['cfg'] !== 'O') {
			if ($scripts['check']) {
				$rec = self::stepCheck($t, $scripts['check'], $ip, $mode);
				$recs[] = $rec;
				$state = self::foldState($state, $rec);
			}
			if ($state['cfg'] !== 'O') {
				$rec = self::makeRec($t, 'restart', $mode, $scripts['restart'], $ip);
				$rec['reason'] = '재기동 안 함: 설정 변경이 O 가 아님'
					.($scripts['check'] ? '' : ' (확인 스크립트를 고르면 재기동 전에 확인합니다)');
				$recs[] = $rec;

				return $recs;
			}
		}

		$rec = self::makeRec($t, 'restart', $mode, $scripts['restart'], $ip);
		[$ok, $out] = self::execute($scripts['restart'], $t['hostid']);
		$rec['out'] = $out;

		if (!$ok) {
			if (self::isConnectionDrop($out)) {
				$rec['ok'] = true;
				$rec['rst'] = 'pending';
				$rec['reason'] = '요청 중 연결 끊김/시간 초과: 재기동이 이미 진행됐을 수 있음 → 응답 확인으로 판단 ('.$out.')';
			}
			else {
				$rec['rst'] = 'X';
				$rec['reason'] = '재기동 요청 실패: '.$out;
			}

			return array_merge($recs, [$rec]);
		}

		$fail = self::restartOutputFailure($out, $conf['restart']['fail_patterns'] ?? []);
		if ($fail !== null) {
			$rec['rst'] = 'X';
			$rec['reason'] = '재기동 요청 실패: '.$fail;
		}
		else {
			$rec['ok'] = true;
			$rec['rst'] = 'pending';
		}

		return array_merge($recs, [$rec]);
	}

	/**
	 * 재기동 후 응답 확인 (한 번 시도).
	 *
	 * 확인 스크립트가 있으면 실행해서 에이전트가 다시 응답하는지 본다.
	 * 없으면 Zabbix 의 agent.ping 아이템이 재기동 요청 뒤에 1 을 받았는지 본다.
	 * 마지막 시도($final)가 아니면 실패해도 기록하지 않고 [null, 이유] 를 돌려준다 (화면이 잠시 뒤 다시 부른다).
	 *
	 * @return array  [기록 또는 null, 기다리는 이유]
	 */
	public static function stepVerify(array $t, array $scripts, array $state, string $ip, string $mode,
			array $conf, bool $final): array {
		$delay = (int) ($conf['restart']['delay'][$t['os']] ?? 45);
		$rec = self::makeRec($t, 'verify', $mode, $scripts['check'], $ip);

		if (!$state['rst_clock']) {
			$rec['reason'] = '응답 확인 안 함: 재기동 요청 기록이 없음';

			return [$rec, ''];
		}
		if (empty($state['rst_req'])) {
			// 재기동 요청 자체가 실패한 호스트는 재시작이 일어나지 않았다. 여기서 응답을 확인하면 잘못 O 가 된다.
			$rec['reason'] = '응답 확인 안 함: 마지막 재기동 요청이 실패함 ("재기동만" 으로 다시 실행)';

			return [$rec, ''];
		}

		$left = $state['rst_clock'] + $delay - time();
		if ($left > 0) {
			return [null, '재기동 대기 중 ('.$left.'초 남음)'];
		}

		if ($scripts['check']) {
			[$ok, $out] = self::execute($scripts['check'], $t['hostid']);
			$rec['out'] = $out;

			if ($ok) {
				[$jok, $value, $reason] = self::judge($out, $ip);
				$rec['ok'] = true;
				$rec['rst'] = 'O';
				$rec['value'] = $value;
				$rec['cfg'] = $jok ? 'O' : 'X';
				$rec['reason'] = $jok ? '' : '재기동 후 응답은 있으나 '.$reason;

				return [$rec, ''];
			}

			$why = '에이전트 응답 없음: '.$out;
		}
		else {
			$items = API::Item()->get([
				'output' => ['lastclock', 'lastvalue'],
				'hostids' => $t['hostid'],
				'filter' => ['key_' => 'agent.ping'],
				'webitems' => false
			]);

			if (!$items) {
				$rec['rst'] = 'unknown';
				$rec['reason'] = '응답 확인 방법 없음: 확인 스크립트가 없고 agent.ping 아이템도 없음';

				return [$rec, ''];
			}

			$item = $items[0];
			if ((int) $item['lastclock'] > $state['rst_clock'] + $delay && (string) $item['lastvalue'] === '1') {
				$rec['ok'] = true;
				$rec['rst'] = 'O';
				$rec['value'] = 'agent.ping=1 ('.date('H:i:s', $item['lastclock']).')';

				return [$rec, ''];
			}

			$why = 'agent.ping 이 재기동 뒤에 아직 안 들어옴 (마지막 '
				.($item['lastclock'] ? date('H:i:s', $item['lastclock']).' 값 '.$item['lastvalue'] : '없음').')';
		}

		if (!$final) {
			return [null, $why];
		}

		$rec['rst'] = 'X';
		$rec['reason'] = '재기동 후 응답 없음 (에이전트가 내려갔을 수 있음, 서버에서 직접 확인 필요): '.$why;

		return [$rec, ''];
	}

	/**
	 * 원격 명령 오류 중 "연결이 끊김/시간 초과" (재기동 때문에 에이전트가 먼저 내려간 경우).
	 */
	public static function isConnectionDrop(string $err): bool {
		if (strpos($err, '서버 응답 지연') === 0) {
			return false;
		}

		return (bool) preg_match('/Timeout while executing|ZBX_TCP_READ|Connection reset|Connection closed|'
			.'Cannot read|connection lost|timed out/i', $err);
	}

	/**
	 * 재기동 스크립트 출력에서 실패 문구를 찾는다. 알려진 원인은 설명을 붙인다.
	 */
	public static function restartOutputFailure(string $out, array $patterns): ?string {
		$hit = false;
		foreach ($patterns as $p) {
			if (@preg_match($p, $out)) {
				$hit = true;
				break;
			}
		}
		if (!$hit) {
			return null;
		}

		$hints = [
			'/Interactive authentication required/i' => '에이전트 실행 계정에 systemd-run 권한 없음 (root 가 아님)',
			'/command not found/i' => '명령 없음 (systemd-run 이 없는 OS 이거나 경로가 다름)',
			'/No such file or directory/i' => '파일/경로 없음 (예: /zabbix/sbin 의 stop.sh, start.sh)',
			'/Access is denied|Access denied|액세스가 거부/iu' => '권한 없음 (예약 작업/서비스 제어 권한)',
			'/Permission denied/i' => '권한 없음'
		];
		$hint = '';
		foreach ($hints as $p => $h) {
			if (preg_match($p, $out)) {
				$hint = $h.' - ';
				break;
			}
		}

		return $hint.mb_substr(preg_replace('/\s+/', ' ', $out), 0, 300);
	}

	public static function emptyState(): array {
		return [
			'cfg' => '', 'cfg_reason' => '', 'value' => '', 'cfg_clock' => 0,
			'rst' => '', 'rst_reason' => '', 'rst_out' => '', 'rst_clock' => 0, 'rst_done' => 0, 'rst_req' => false,
			'clock' => 0, 'user' => '', 'step' => ''
		];
	}

	/**
	 * 기록 한 줄을 상태에 반영한다.
	 */
	public static function foldState(?array $s, array $r): array {
		$s = $s ?? self::emptyState();

		// 예전 형식(단계 구분 없이 한 줄) 기록
		if (!isset($r['step'])) {
			$restart_fail = strpos((string) ($r['reason'] ?? ''), '재시작 실패') === 0;
			$r = [
				'step' => 'apply',
				'cfg' => $restart_fail ? 'O' : ($r['result'] ?? 'X'),
				'rst' => $restart_fail ? 'X' : (($r['restart_out'] ?? '') !== '' ? 'pending' : null),
				'reason' => (string) ($r['reason'] ?? ''),
				'value' => (string) ($r['value'] ?? ''),
				'out' => (string) ($r['restart_out'] ?? '')
			] + $r;
		}

		if ($r['cfg'] !== null) {
			// 설정이 새로 바뀌었으면(O 가 아니던 것이 O) 이전 재기동은 의미가 없다 → 재기동 미실행으로 되돌린다.
			if ($r['cfg'] === 'O' && $s['cfg'] !== 'O' && $r['step'] === 'apply') {
				$s['rst'] = '';
				$s['rst_reason'] = '';
				$s['rst_out'] = '';
				$s['rst_clock'] = 0;
				$s['rst_done'] = 0;
				$s['rst_req'] = false;
			}
			$s['cfg'] = $r['cfg'];
			$s['cfg_clock'] = $r['clock'];
			if ($r['value'] !== '') {
				$s['value'] = $r['value'];
			}
			$s['cfg_reason'] = ($r['step'] === 'verify') ? ($r['cfg'] === 'O' ? '' : $r['reason']) : $r['reason'];
		}

		if ($r['rst'] !== null) {
			$s['rst'] = $r['rst'];
			if ($r['step'] === 'restart') {
				$s['rst_clock'] = $r['clock'];
				$s['rst_done'] = 0;
				// 재기동 요청이 받아들여졌는지 (실패했으면 재시작이 일어나지 않았으므로 응답 확인을 하지 않는다)
				$s['rst_req'] = ($r['rst'] === 'pending');
				$s['rst_out'] = $r['out'];
				$s['rst_reason'] = $r['reason'];
			}
			else {
				$s['rst_done'] = $r['clock'];
				$s['rst_reason'] = ($r['rst'] === 'O') ? '' : $r['reason'];
			}
		}
		elseif ($r['step'] === 'restart' && $r['reason'] !== '') {
			// 재기동을 하지 않은 이유(설정 O 아님 등)는 상태를 바꾸지 않고 사유만 보여준다.
			$s['rst_reason'] = $r['reason'];
		}

		$s['clock'] = $r['clock'];
		$s['user'] = $r['user'] ?? '';
		$s['step'] = $r['step'];

		return $s;
	}

	/**
	 * 호스트 전체 결과: 설정 변경 X 또는 재기동 X 이면 X, 설정 변경 O 이면 O, 아무것도 안 했으면 ''.
	 */
	public static function overall(array $s): string {
		if ($s['cfg'] === 'X' || $s['rst'] === 'X') {
			return 'X';
		}

		return $s['cfg'] === 'O' ? 'O' : '';
	}

	/**
	 * 변경여부 칸에 쓸 글자.
	 *   O                                 설정 변경 O, 재기동 후 응답 확인 O
	 *   O (재기동 안 함)                  설정만 바꿈
	 *   O (재기동 요청됨, 응답 확인 전)
	 *   X (설정 변경 O / 재기동 실패: …)
	 *   X (설정 변경 실패: …)
	 */
	public static function cellText(array $s): string {
		// 사유가 이미 "재기동 …" 으로 시작하면 앞말을 다시 붙이지 않는다.
		$rst_reason = (mb_strpos($s['rst_reason'], '재기동') === 0) ? $s['rst_reason'] : '재기동 실패: '.$s['rst_reason'];

		if ($s['cfg'] === 'X') {
			return 'X (설정 변경 실패: '.$s['cfg_reason'].($s['rst'] === 'X' ? ' / '.$rst_reason : '').')';
		}

		if ($s['cfg'] === 'O') {
			switch ($s['rst']) {
				case 'O':
					return 'O';
				case 'X':
					return 'X (설정 변경 O / '.$rst_reason.')';
				case 'pending':
					return 'O (재기동 요청됨, 응답 확인 전)';
				case 'unknown':
					return 'O (재기동 요청됨, 응답 확인 못 함: '.$s['rst_reason'].')';
				default:
					return 'O (재기동 안 함)';
			}
		}

		if ($s['rst'] === 'X') {
			return 'X ('.$rst_reason.')';
		}

		return '';
	}

	/**
	 * 화면 "변경된 값 / 사유" 칸.
	 */
	public static function detailText(array $s): string {
		$lines = [];

		if ($s['cfg'] === 'O') {
			$lines[] = '설정: '.$s['value'].($s['cfg_reason'] !== '' ? ' ('.$s['cfg_reason'].')' : '');
		}
		elseif ($s['cfg'] === 'X') {
			$lines[] = '설정 실패: '.$s['cfg_reason'];
		}

		if ($s['rst'] !== '' || $s['rst_reason'] !== '') {
			$when = $s['rst_clock'] ? ' '.date('H:i:s', $s['rst_clock']).' 요청' : '';
			$when .= $s['rst_done'] ? ', '.date('H:i:s', $s['rst_done']).' 확인' : '';
			$lines[] = '재기동: '.self::RST_LABEL[$s['rst']].($when !== '' ? ' ('.trim($when).')' : '')
				.($s['rst_reason'] !== '' ? ' - '.$s['rst_reason'] : '');
		}

		return implode("\n", $lines);
	}

	/**
	 * 원본 엑셀에 변경여부를 채운 xlsx 바이트.
	 */
	public function buildResultExcel(string $source, array $sheets, array $states): string {
		$xlsx = new Xlsx($source);
		$names = $xlsx->getSheetNames();

		foreach ($sheets as $sheet => $info) {
			if (!in_array($sheet, $names, true)) {
				continue;
			}
			// 머리글에 변경여부 칸이 없었으면 만들어 준다.
			if ($info['header_row'] > 0) {
				$header = $xlsx->getRows($sheet)[$info['header_row']][$info['result']] ?? '';
				if (trim($header) === '') {
					$xlsx->setCell($sheet, $info['result'].$info['header_row'], $this->conf['excel']['result_header']);
				}
			}
		}

		// $states: [key => 상태] (Store::getStates). key 는 "시트|행".
		foreach ($states as $key => $st) {
			$pos = strrpos($key, '|');
			$sheet = substr($key, 0, (int) $pos);
			$row = (string) substr($key, (int) $pos + 1);
			$text = self::cellText($st);
			if ($text === '' || !isset($sheets[$sheet]) || !in_array($sheet, $names, true) || !ctype_digit($row)) {
				continue;
			}
			$xlsx->setCell($sheet, $sheets[$sheet]['result'].$row, $text);
		}

		return $xlsx->save();
	}
}
