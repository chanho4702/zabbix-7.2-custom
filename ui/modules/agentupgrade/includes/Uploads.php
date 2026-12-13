<?php declare(strict_types = 0);
/*
 * 패치 파일을 웹 서버의 patch_dir 에 올리고 지운다. DB 에는 넣지 않는다.
 *
 * 화면이 파일을 작은 조각으로 나눠 보낸다 (php.ini 의 업로드 제한이 보통 2MB 라서).
 * 조각은 숨김 파일(.upload-*.part)에 이어 붙이고, 끝까지 받아 검사를 통과하면 그때 진짜 이름으로 바꾼다.
 * 그래서 중간에 끊겨도 반쪽짜리 파일이 목록에 나오지 않는다.
 */

namespace Modules\AgentUpgrade\Includes;

class Uploads {

	private array $conf;
	private string $dir;

	public function __construct(array $conf) {
		$this->conf = $conf;
		$this->dir = rtrim((string) $conf['patch_dir'], '/\\');
	}

	/** 올릴 수 없는 이유. 올릴 수 있으면 null. */
	public function problem(): ?string {
		if ((int) $this->conf['upload_max_mb'] <= 0) {
			return '설정 파일에서 올리기 기능이 꺼져 있습니다 (upload_max_mb).';
		}

		if ($this->dir === '') {
			return '설정 파일의 patch_dir 가 비어 있습니다. 패치 파일을 둘 웹 서버 폴더를 적으세요.';
		}

		if (is_dir($this->dir) && is_writable($this->dir)) {
			return null;
		}

		$user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? posix_geteuid()) : 'PHP계정';

		return '패치 폴더에 쓸 수 없습니다. 웹 서버에서 한 번만 실행하세요: mkdir -p '.$this->dir.' && chown '.$user.' '.$this->dir
			.'   (SELinux 를 쓰면: chcon -R -t httpd_sys_rw_content_t '.$this->dir.')';
	}

	/**
	 * 조각 하나를 받는다.
	 *
	 * @param string $key     이번 올리기를 구별하는 값 (화면이 만든 16진수 32자)
	 * @param int    $offset  이 조각의 위치
	 * @param int    $total   파일 전체 크기
	 * @param string $chunk   조각이 담긴 임시 파일
	 *
	 * @return array  ['received' => 지금까지 받은 크기], 끝났으면 ['done' => true, 'sha256'], 안 되면 ['error']
	 */
	public function receive(string $name, string $key, int $offset, int $total, bool $overwrite, string $chunk): array {
		$problem = $this->problem() ?? Rules::uploadNameProblem($name, $this->conf);

		if ($problem === null && !preg_match('/^[0-9a-f]{32}$/D', $key)) {
			$problem = '입력값이 올바르지 않습니다.';
		}

		if ($problem === null && ($total < 1 || $total > (int) $this->conf['upload_max_mb'] * 1024 * 1024)) {
			$problem = $total < 1 ? '빈 파일입니다' : '파일이 너무 큽니다. 최대 '.$this->conf['upload_max_mb'].'MB (설정 파일의 upload_max_mb)';
		}

		if ($problem !== null) {
			return ['error' => $problem];
		}

		$path = $this->dir.'/'.$name;

		if (file_exists($path) && !$overwrite) {
			return ['error' => '같은 이름의 파일이 이미 있습니다. 바꾸려면 "덮어쓰기" 를 체크하세요'];
		}

		$part = $this->dir.'/.upload-'.$key.'.part';

		if ($offset === 0) {
			$this->clean();
			$free = @disk_free_space($this->dir);

			if ($free !== false && $free < $total + 50 * 1024 * 1024) {
				return ['error' => '웹 서버의 디스크 공간이 부족합니다. 남은 공간 '.intdiv((int) $free, 1024 * 1024).'MB'];
			}
		}

		clearstatcache(true, $part);

		if (($offset === 0) === file_exists($part) || ($offset > 0 && filesize($part) !== $offset)) {
			return ['error' => '파일 조각의 순서가 맞지 않습니다. 다시 올리세요'];
		}

		$data = (string) @file_get_contents($chunk);
		$size = $offset + strlen($data);

		if ($data === '' || $size > $total || @file_put_contents($part, $data, FILE_APPEND | LOCK_EX) !== strlen($data)) {
			@unlink($part);

			return ['error' => '웹 서버에 저장하지 못했습니다. 디스크 공간과 폴더 권한을 확인하세요'];
		}

		return $size < $total ? ['received' => $size] : $this->finish($name, $part, $path, $total, $overwrite);
	}

	private function finish(string $name, string $part, string $path, int $total, bool $overwrite): array {
		clearstatcache(true, $part);
		$problem = filesize($part) === $total ? Rules::uploadContentProblem($name, $part) : '크기가 맞지 않습니다. 다시 올리세요';
		$sha256 = (string) hash_file('sha256', $part);

		// 대상 서버가 내려받을 때 쓰는 웹 서버 계정이 PHP 계정과 다를 수 있다.
		@chmod($part, 0644);

		if ($problem === null && !$overwrite && !@link($part, $path)) {
			// link 는 같은 이름이 있으면 실패한다. 두 사람이 동시에 올려도 덮어쓰지 않는다. link 가 안 되는 디스크면 rename 을 쓴다.
			$problem = file_exists($path) ? '같은 이름의 파일이 이미 있습니다' : (@rename($part, $path) ? null : '파일을 저장하지 못했습니다');
		}
		elseif ($problem === null && $overwrite && !@rename($part, $path)) {
			$problem = '파일을 바꾸지 못했습니다. 폴더 권한을 확인하세요';
		}

		@unlink($part);
		clearstatcache();

		return $problem === null ? ['done' => true, 'sha256' => $sha256] : ['error' => $problem];
	}

	/** @return string|null  못 지운 이유 */
	public function delete(string $name): ?string {
		$path = Rules::listFiles($this->conf)['files'][$name]['path'] ?? null;

		if ($path === null) {
			return '패치 폴더에 없는 파일입니다: '.$name;
		}

		return @unlink($path) ? null : '파일을 지우지 못했습니다. 폴더 권한을 확인하세요: '.$path;
	}

	/** 올리다 만 조각 중 하루가 지난 것을 지운다. */
	private function clean(): void {
		foreach (scandir($this->dir) ?: [] as $name) {
			if (preg_match('/^\.upload-[0-9a-f]{32}\.part$/D', $name) && (int) @filemtime($this->dir.'/'.$name) < time() - 86400) {
				@unlink($this->dir.'/'.$name);
			}
		}
	}

	/**
	 * 대상 서버처럼 로그인 없이 patch_url 로 열어 본다. 웹 서버가 자기 자신에게 묻는 것이라, 대상 서버의 방화벽까지는 알 수 없다.
	 *
	 * @param array $file  Rules::listFiles 의 한 줄
	 *
	 * @return array  ['ok' => true|false|null (확인 못 함), 'text' => 설명]
	 */
	public static function checkOpen(array $file): array {
		if (!preg_match('#^https?://#i', $file['url'])) {
			return ['ok' => false, 'text' => '설정 파일에 patch_url 이 비어 있습니다.'];
		}

		// 다른 주소(로그인 화면)로 보내는지 봐야 하므로 따라가지 않는다. 앞부분만 읽는다.
		$context = stream_context_create([
			'http' => ['timeout' => 5, 'follow_location' => 0, 'ignore_errors' => true, 'header' => 'Range: bytes=0-63'],
			'ssl' => ['verify_peer' => true]
		]);
		$stream = @fopen($file['url'], 'rb', false, $context);

		if ($stream === false) {
			return ['ok' => null, 'text' => '웹 서버에서 '.$file['url'].' 에 접속하지 못해 확인하지 못했습니다. 조사에서 대상 서버별로 확인합니다.'];
		}

		$head = (string) stream_get_contents($stream, 64);
		$status = preg_match('#^HTTP/\S+ (\d+)#', (string) (stream_get_meta_data($stream)['wrapper_data'][0] ?? ''), $match) ? (int) $match[1] : 0;
		fclose($stream);

		if (in_array($status, [200, 206], true) && $head !== '' && $head === (string) @file_get_contents($file['path'], false, null, 0, strlen($head))) {
			return ['ok' => true, 'text' => '로그인 없이 열립니다.'];
		}

		return ['ok' => false, 'text' => match (true) {
			in_array($status, [301, 302, 303, 307, 308], true) => '다른 주소(로그인 화면일 수 있음)로 넘어갑니다. 웹 서버 설정에서 이 폴더를 인증에서 빼세요.',
			in_array($status, [401, 403], true) => '접근이 막혀 있습니다 (HTTP '.$status.'). 웹 서버 설정에서 이 폴더를 인증 없이 열리게 하세요.',
			$status === 404 => '주소에 파일이 없습니다 (HTTP 404). patch_url 이 patch_dir 폴더를 가리키는지 확인하세요.',
			default => '다른 내용이 열립니다 (HTTP '.$status.'). patch_url 이 patch_dir 폴더를 가리키는지, 로그인 화면이 나오는지 확인하세요.'
		}];
	}
}
