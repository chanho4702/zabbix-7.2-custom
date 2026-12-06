<?php
/**
 * 아주 작은 zip 읽기/쓰기 (xlsx 용).
 *
 * 왜 직접 만드나: Zabbix 5.0.2 공식 이미지(그리고 RHEL 기본 PHP)에는 zip 확장(ZipArchive)이 없다.
 * zlib(gzinflate/gzdeflate) 는 PHP 기본 구성에 들어 있으므로 그것만 쓴다.
 * zip64, 암호화, 분할 압축은 지원하지 않는다 (엑셀이 만드는 일반 xlsx 에는 필요 없다).
 */

namespace Modules\AgentConf\Lib;

class SimpleZip {

	/**
	 * zip 바이트를 읽어 [이름 => 내용] 배열로 돌려준다 (순서 유지).
	 *
	 * @throws \RuntimeException
	 */
	public static function read(string $bin): array {
		// End of central directory 레코드는 파일 맨 끝 쪽에 있다 (마지막 서명을 찾는다).
		$eocd = strrpos($bin, "PK\x05\x06");
		if ($eocd === false) {
			throw new \RuntimeException('zip(xlsx) 형식이 아닙니다.');
		}
		$e = unpack('vdisk/vcddisk/vcount_disk/vcount/Vcd_size/Vcd_offset', substr($bin, $eocd + 4, 16));
		$pos = $e['cd_offset'];
		$files = [];

		for ($i = 0; $i < $e['count']; $i++) {
			if (substr($bin, $pos, 4) !== "PK\x01\x02") {
				throw new \RuntimeException('zip 중앙 디렉터리가 깨졌습니다.');
			}
			$h = unpack('vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Voffset',
				substr($bin, $pos + 4, 42)
			);
			$name = substr($bin, $pos + 46, $h['nlen']);
			$pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];

			$lh = unpack('vnlen/velen', substr($bin, $h['offset'] + 26, 4));
			$data = substr($bin, $h['offset'] + 30 + $lh['nlen'] + $lh['elen'], $h['csize']);

			if ($h['method'] == 8) {
				$data = gzinflate($data);
				if ($data === false) {
					throw new \RuntimeException('zip 압축 해제 실패: '.$name);
				}
			}
			elseif ($h['method'] != 0) {
				throw new \RuntimeException('지원하지 않는 zip 압축 방식: '.$name);
			}

			if (substr($name, -1) !== '/') {
				$files[$name] = $data;
			}
		}

		return $files;
	}

	/**
	 * [이름 => 내용] 배열로 zip 바이트를 만든다 (deflate).
	 */
	public static function write(array $files): string {
		$out = '';
		$cd = '';
		$t = getdate();
		$dos_time = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
		$dos_date = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];

		foreach ($files as $name => $data) {
			$name = (string) $name;
			$crc = crc32($data);
			$comp = gzdeflate($data, 6);
			$offset = strlen($out);

			// 0x0800 = 파일 이름이 UTF-8
			$out .= "PK\x03\x04".pack('vvvvvVVVvv', 20, 0x0800, 8, $dos_time, $dos_date, $crc, strlen($comp),
				strlen($data), strlen($name), 0
			).$name.$comp;

			$cd .= "PK\x01\x02".pack('vvvvvvVVVvvvvvVV', 20, 20, 0x0800, 8, $dos_time, $dos_date, $crc, strlen($comp),
				strlen($data), strlen($name), 0, 0, 0, 0, 0, $offset
			).$name;
		}

		return $out.$cd."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($cd), strlen($out), 0);
	}
}
