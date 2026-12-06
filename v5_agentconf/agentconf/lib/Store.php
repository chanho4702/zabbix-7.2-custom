<?php
/**
 * 파일 저장소 (DB 테이블을 만들지 않는다).
 *
 * data/
 *   runs/<runid>/source.xlsx    올린 엑셀 원본
 *   runs/<runid>/meta.json      파일 이름, 올린 사람, 시각, 시트별 건수
 *   runs/<runid>/targets.json   엑셀에서 읽은 대상 + Zabbix 호스트 매칭 결과
 *   runs/<runid>/results.jsonl  실행 결과 (한 줄에 하나, 실행할 때마다 덧붙임 = 이력/로그)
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

	public function appendResult(string $runid, array $result): void {
		file_put_contents($this->runDir($runid).'/results.jsonl',
			json_encode($result, JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX
		);

		$line = date('Y-m-d H:i:s', $result['clock']).' ['.$runid.'] '.$result['user'].' '.$result['os'].' '
			.$result['name'].' '.$result['result'].($result['reason'] !== '' ? ' '.$result['reason'] : '')
			.' | '.str_replace(["\r", "\n"], [' ', ' / '], $result['value'])."\n";
		file_put_contents($this->dir.'/agentconf.log', $line, FILE_APPEND | LOCK_EX);
	}

	/**
	 * 한 업로드의 실행 이력 전체 (오래된 것부터).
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
	 * 행(key)별 마지막 결과.
	 */
	public function getLatestResults(string $runid): array {
		$latest = [];
		foreach ($this->getResults($runid) as $row) {
			$latest[$row['key']] = $row;
		}

		return $latest;
	}

	/**
	 * 하단 조회. 모든 업로드(또는 하나)의 결과에서 조건에 맞는 것 (새것부터).
	 *
	 * @param array $f  runid, name, os, result(''|O|X), from(ts), to(ts), latest(bool)
	 */
	public function search(array $f, int $limit): array {
		$runids = ($f['runid'] !== '' && $this->hasRun($f['runid']))
			? [$f['runid']]
			: array_keys($this->listRuns(PHP_INT_MAX));
		$out = [];

		foreach ($runids as $runid) {
			$rows = $f['latest'] ? array_values($this->getLatestResults($runid)) : $this->getResults($runid);
			$filename = $this->getMeta($runid)['filename'] ?? '';

			foreach ($rows as $row) {
				if ($f['name'] !== '' && mb_stripos($row['name'].' '.$row['host'], $f['name']) === false) {
					continue;
				}
				if ($f['os'] !== '' && $row['os'] !== $f['os']) {
					continue;
				}
				if ($f['result'] !== '' && $row['result'] !== $f['result']) {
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
