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

	public static function loadConfig(): array {
		return require dirname(__DIR__).'/conf/agentconf.conf.php';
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

	/**
	 * 대상 한 건 처리: 적용 → 확인 → (O 이면) 재시작.
	 *
	 * @param array $scripts ['apply' => id, 'check' => id, 'restart' => id]
	 */
	public static function runOne(array $target, array $scripts, string $ip, bool $skip_unavailable = true): array {
		$res = [
			'key' => $target['key'],
			'sheet' => $target['sheet'],
			'row' => $target['row'],
			'os' => $target['os'],
			'name' => $target['name'],
			'host' => $target['host'],
			'hostid' => $target['hostid'],
			'result' => 'X',
			'reason' => '',
			'value' => '',
			'apply_out' => '',
			'check_out' => '',
			'restart_out' => '',
			'scripts' => $scripts,
			'ip' => $ip,
			'clock' => time(),
			'user' => CWebUser::$data['alias'] ?? ''
		];

		if (!$target['hostid']) {
			$res['reason'] = 'Zabbix 에 호스트 없음';

			return $res;
		}
		if (!$scripts['apply']) {
			$res['reason'] = '적용 스크립트 미선택';

			return $res;
		}

		// 서버의 trapper 를 붙잡지 않도록, Zabbix 가 이미 "응답 없음"으로 보는 에이전트는 실행하지 않는다.
		if ($skip_unavailable) {
			$host = API::Host()->get(['output' => ['available', 'error'], 'hostids' => $target['hostid']]);
			if ($host && $host[0]['available'] == HOST_AVAILABLE_FALSE) {
				$res['reason'] = '실행 안 함: Zabbix 에서 에이전트 응답 없음'
					.($host[0]['error'] !== '' ? ' ('.$host[0]['error'].')' : '');

				return $res;
			}
		}

		[$ok, $out] = self::execute($scripts['apply'], $target['hostid']);
		$res['apply_out'] = $out;
		if (!$ok) {
			$res['reason'] = '적용 실패: '.$out;

			return $res;
		}

		$check_out = $out;
		if ($scripts['check']) {
			[$ok, $check_out] = self::execute($scripts['check'], $target['hostid']);
			$res['check_out'] = $check_out;
			if (!$ok) {
				$res['reason'] = '확인 실패: '.$check_out;

				return $res;
			}
		}

		[$ok, $value, $reason] = self::judge($check_out, $ip);
		$res['value'] = $value;
		$res['reason'] = $reason;
		$res['result'] = $ok ? 'O' : 'X';

		if ($ok && $scripts['restart']) {
			[$rok, $rout] = self::execute($scripts['restart'], $target['hostid']);
			$res['restart_out'] = $rok ? ($rout !== '' ? $rout : '재시작 요청됨') : '재시작 실패: '.$rout;
			if (!$rok) {
				$res['reason'] = '재시작 실패: '.$rout;
			}
		}

		return $res;
	}

	/**
	 * 변경여부 칸에 쓸 글자.
	 */
	public static function cellText(array $res): string {
		if ($res['result'] === 'O') {
			return ($res['reason'] !== '') ? 'O ('.$res['reason'].')' : 'O';
		}

		return 'X ('.$res['reason'].')';
	}

	/**
	 * 원본 엑셀에 변경여부를 채운 xlsx 바이트.
	 */
	public function buildResultExcel(string $source, array $sheets, array $latest): string {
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

		foreach ($latest as $res) {
			if (!isset($sheets[$res['sheet']]) || !in_array($res['sheet'], $names, true)) {
				continue;
			}
			$xlsx->setCell($res['sheet'], $sheets[$res['sheet']]['result'].$res['row'], self::cellText($res));
		}

		return $xlsx->save();
	}
}
