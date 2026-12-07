<?php
/**
 * 파일 저장소 (DB 테이블을 만들지 않는다).
 *
 * data/
 *   runs/<runid>/source.xlsx    올린 엑셀 원본
 *   runs/<runid>/meta.json      파일 이름, 올린 사람, 시각, 시트별 건수
 *   runs/<runid>/targets.json   엑셀에서 읽은 대상 + Zabbix 호스트 매칭 결과
 *   runs/<runid>/results.jsonl  실행 기록 (단계마다 한 줄: 적용/확인/재기동/재기동 응답 확인. 덧붙이기만 함 = 이력/로그)
 *   agentconf.log               사람이 읽는 실행 로그 (실패 사유 포함)
 */

namespace Modules\AgentConf\Lib;

class Store {

	private $dir;

	public function __construct(string $dir) {
		$this->dir = rtrim($dir, '/\\');
	}

	public static function fromConfig(array $conf): self {
		$dir = trim($conf['data_dir'] ?? '');

		return new self($dir !== '' ? $dir : dirname(__DIR__).'/data');
	}

	public function getDir(): string {
		return $this->dir;
	}

	/**
	 * 저장 폴더를 쓸 수 있는지. 문제가 있으면 안내 문구, 없으면 null.
	 */
	public function checkWritable(): ?string {
		if (!is_dir($this->dir.'/runs') && !@mkdir($this->dir.'/runs', 0770, true)) {
			return '저장 폴더를 만들 수 없습니다: '.$this->dir.'/runs (웹 서버 계정 쓰기 권한 확인)';
		}
		if (!is_writable($this->dir.'/runs')) {
			return '저장 폴더에 쓸 수 없습니다: '.$this->dir.'/runs (웹 서버 계정 쓰기 권한 확인)';
		}

		return null;
	}

	public static function isRunId($runid): bool {
		return is_string($runid) && preg_match('/^\d{8}_\d{6}_[0-9a-f]{6}$/', $runid);
	}

	public function createRun(string $filename, string $bin, array $targets, array $meta): string {
		$runid = date('Ymd_His').'_'.bin2hex(random_bytes(3));
		$path = $this->runDir($runid);

		if (!@mkdir($path, 0770, true)) {
			throw new \RuntimeException('저장 폴더를 만들 수 없습니다: '.$path);
		}

		file_put_contents($path.'/source.xlsx', $bin);
		file_put_contents($path.'/targets.json', json_encode($targets, JSON_UNESCAPED_UNICODE));
		file_put_contents($path.'/meta.json', json_encode($meta + [
			'runid' => $runid,
			'filename' => $filename,
			'created' => time()
		], JSON_UNESCAPED_UNICODE));

		return $runid;
	}

	public function hasRun(string $runid): bool {
		return self::isRunId($runid) && is_file($this->runDir($runid).'/meta.json');
	}

	public function getMeta(string $runid): array {
		return json_decode((string) @file_get_contents($this->runDir($runid).'/meta.json'), true) ?: [];
	}

	public function getTargets(string $runid): array {
		return json_decode((string) @file_get_contents($this->runDir($runid).'/targets.json'), true) ?: [];
	}

	public function getSource(string $runid): string {
		return (string) @file_get_contents($this->runDir($runid).'/source.xlsx');
	}

	/**
	 * 최근 업로드 목록 (새것부터).
	 */
	public function listRuns(int $limit = 50): array {
		$dirs = glob($this->dir.'/runs/*', GLOB_ONLYDIR) ?: [];
		rsort($dirs);
		$runs = [];

		foreach ($dirs as $d) {
			$runid = basename($d);
			if (self::isRunId($runid) && is_file($d.'/meta.json')) {
				$runs[$runid] = $this->getMeta($runid);
				if (count($runs) >= $limit) {
					break;
				}
			}
		}

		return $runs;
	}

	/**
	 * 실행 기록 한 줄 덧붙이기 (단계마다 한 줄).
	 */
	public function appendResult(string $runid, array $rec): void {
		file_put_contents($this->runDir($runid).'/results.jsonl',
			json_encode($rec, JSON_UNESCAPED_UNICODE)."
", FILE_APPEND | LOCK_EX
		);

		$state = [];
		if ($rec['cfg'] !== null) {
			$state[] = '설정 '.$rec['cfg'];
		}
		if ($rec['rst'] !== null) {
			$state[] = '재기동 '.$rec['rst'];
		}
		$line = date('Y-m-d H:i:s', $rec['clock']).' ['.$runid.'] '.$rec['user'].' '.$rec['os'].' '.$rec['name']
			.' '.(AgentConfService::STEP_LABEL[$rec['step']] ?? $rec['step']).'#'.$rec['scriptid']
			.' '.($rec['ok'] ? 'OK' : 'NG').($state ? ' ('.implode(', ', $state).')' : '')
			.($rec['reason'] !== '' ? ' '.$rec['reason'] : '')
			.' | '.str_replace(["
", "
"], [' ', ' / '], $rec['value'] !== '' ? $rec['value'] : $rec['out'])."
";
		file_put_contents($this->dir.'/agentconf.log', $line, FILE_APPEND | LOCK_EX);
	}

	/**
	 * 한 업로드의 실행 기록 전체 (오래된 것부터).
	 */
	public function getResults(string $runid): array {
		$file = $this->runDir($runid).'/results.jsonl';
		$out = [];

		if (is_file($file)) {
			foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
				$row = json_decode($line, true);
				if (is_array($row)) {
					$row['runid'] = $runid;
					$out[] = $row;
				}
			}
		}

		return $out;
	}

	/**
	 * 행(key)별 현재 상태 (설정 변경 / 재기동). 기록을 차례로 접어서 만든다.
	 */
	public function getStates(string $runid): array {
		$states = [];
		foreach ($this->getResults($runid) as $rec) {
			$states[$rec['key']] = AgentConfService::foldState($states[$rec['key']] ?? null, $rec);
		}

		return $states;
	}

	/**
	 * 하단 조회 (새것부터).
	 *   latest = true  : 호스트별 현재 상태 한 줄씩
	 *   latest = false : 실행 기록(단계별) 전체
	 *
	 * @param array $f  runid, name, os, cfg(''|O|X|none), rst(''|O|X|pending|none), from(ts), to(ts), latest(bool)
	 */
	public function search(array $f, int $limit): array {
		$runids = ($f['runid'] !== '' && $this->hasRun($f['runid']))
			? [$f['runid']]
			: array_keys($this->listRuns(PHP_INT_MAX));
		$out = [];

		$match = function (string $want, $have): bool {
			if ($want === '') {
				return true;
			}
			if ($want === 'none') {
				return $have === '' || $have === null;
			}
			if ($want === 'pending') {
				return $have === 'pending' || $have === 'unknown';
			}

			return $have === $want;
		};

		foreach ($runids as $runid) {
			$filename = $this->getMeta($runid)['filename'] ?? '';
			$targets = [];
			foreach ($this->getTargets($runid) as $t) {
				$targets[$t['key']] = $t;
			}

			if ($f['latest']) {
				$rows = [];
				foreach ($this->getStates($runid) as $key => $st) {
					$t = $targets[$key] ?? null;
					if ($t === null) {
						continue;
					}
					$rows[] = [
						'kind' => 'state',
						'runid' => $runid,
						'key' => $key,
						'os' => $t['os'],
						'name' => $t['name'],
						'host' => $t['host'],
						'cfg' => $st['cfg'],
						'rst' => $st['rst'],
						'overall' => AgentConfService::overall($st),
						'cfg_reason' => $st['cfg_reason'],
						'rst_reason' => $st['rst_reason'],
						'value' => $st['value'],
						'reason' => trim(($st['cfg'] === 'X' ? '설정: '.$st['cfg_reason'] : '')."
"
							.($st['rst_reason'] !== '' ? '재기동: '.$st['rst_reason'] : '')),
						'detail' => AgentConfService::detailText($st),
						'out' => $st['rst_out'],
						'step' => $st['step'],
						'clock' => $st['clock'],
						'user' => $st['user']
					];
				}
			}
			else {
				$rows = [];
				foreach ($this->getResults($runid) as $rec) {
					if (!isset($rec['step'])) {
						// 예전 형식 기록
						$st = AgentConfService::foldState(null, $rec);
						$rec += ['step' => 'apply', 'ok' => $rec['result'] === 'O', 'cfg' => $st['cfg'],
							'rst' => $st['rst'] !== '' ? $st['rst'] : null, 'out' => $rec['apply_out'] ?? '',
							'scriptid' => $rec['scripts']['apply'] ?? 0
						];
					}
					$rec['kind'] = 'log';
					$rec['overall'] = $rec['ok'] ? 'O' : 'X';
					$rows[] = $rec;
				}
			}

			foreach ($rows as $row) {
				if ($f['name'] !== '' && mb_stripos($row['name'].' '.$row['host'], $f['name']) === false) {
					continue;
				}
				if ($f['os'] !== '' && $row['os'] !== $f['os']) {
					continue;
				}
				if (!$match($f['cfg'], $row['cfg']) || !$match($f['rst'], $row['rst'])) {
					continue;
				}
				if ($f['from'] && $row['clock'] < $f['from']) {
					continue;
				}
				if ($f['to'] && $row['clock'] > $f['to']) {
					continue;
				}
				$row['filename'] = $filename;
				$out[] = $row;
			}
		}

		usort($out, function ($a, $b) {
			return $b['clock'] <=> $a['clock'];
		});

		return array_slice($out, 0, $limit);
	}

	private function runDir(string $runid): string {
		if (!self::isRunId($runid)) {
			throw new \RuntimeException('잘못된 업로드 ID');
		}

		return $this->dir.'/runs/'.$runid;
	}
}
