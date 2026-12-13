<?php declare(strict_types = 0);
/*
 * 웹 서버의 로그 파일. 어느 서버가, 어느 단계에서, 무엇이, 왜 안 됐는지를 한 줄에 남기고 실패면 출력을 아래에 붙인다.
 * 파일에 쓰지 못해도 패치는 계속한다 (같은 내용이 전용 표에도 있다). 화면이 쓸 수 없다고 알려 준다.
 */

namespace Modules\AgentUpgrade\Includes;

class Log {

	private string $path;
	private int $max_size;

	public function __construct(array $conf) {
		$this->path = (string) $conf['log_file'];
		$this->max_size = (int) $conf['log_max_mb'] * 1024 * 1024;
	}

	public function path(): string {
		return $this->path;
	}

	/** 쓸 수 없는 이유. 문제가 없거나 로그를 쓰지 않으면 null. */
	public function problem(): ?string {
		if ($this->path === '') {
			return null;
		}

		$dir = dirname($this->path);

		if (is_file($this->path) ? is_writable($this->path) : (is_dir($dir) && is_writable($dir))) {
			return null;
		}

		return '로그 파일에 쓸 수 없습니다: '.$this->path.'. 폴더를 만들고 웹 서버 실행 계정('
			.(function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? posix_geteuid()) : 'PHP 계정')
			.')에 쓰기 권한을 주세요. 로그 없이도 패치는 되고, 기록은 화면에서 볼 수 있습니다.';
	}

	/**
	 * @param string $level   INFO / OK / WARN / FAIL
	 * @param array  $fields  [이름 => 값]. 빈 값은 뺀다.
	 * @param string $output  아래에 들여 써서 붙일 출력
	 */
	public function write(string $level, string $event, array $fields = [], string $output = ''): void {
		if ($this->path === '') {
			return;
		}

		$line = date('Y-m-d H:i:s').' ['.$level.'] '.$event;

		foreach ($fields as $name => $value) {
			$value = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string) $value));

			if ($value !== '') {
				$line .= ' | '.$name.'='.$value;
			}
		}

		// 대상 서버가 준 출력이 로그의 새 줄처럼 보이지 않게 줄마다 표시를 붙인다.
		foreach (preg_split('/\r\n|\r|\n/', trim($output)) as $text) {
			if ($text !== '') {
				$line .= "\n    > ".preg_replace('/[\x00-\x08\x0b-\x1f\x7f]+/', ' ', $text);
			}
		}

		clearstatcache(true, $this->path);

		if ($this->max_size > 0 && (int) @filesize($this->path) > $this->max_size) {
			@rename($this->path, $this->path.'.1');
		}

		@file_put_contents($this->path, $line."\n", FILE_APPEND | LOCK_EX);
	}

	/** 로그 끝부분. */
	public function tail(int $bytes): string {
		$size = (int) @filesize($this->path);
		$text = (string) @file_get_contents($this->path, false, null, max(0, $size - $bytes));

		// 중간에서 잘린 첫 줄은 버린다.
		return $size > $bytes ? substr($text, (int) strpos($text, "\n") + 1) : $text;
	}
}
