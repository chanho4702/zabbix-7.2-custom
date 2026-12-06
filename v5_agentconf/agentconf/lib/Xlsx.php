<?php
/**
 * 올린 엑셀(xlsx)을 읽고, 원본 서식을 그대로 둔 채 특정 칸(변경여부)만 고쳐 다시 저장한다.
 *
 * 필요한 PHP 확장: zlib, dom (Zabbix 5.0 웹 서버에 기본으로 있다). zip 확장은 쓰지 않는다.
 */

namespace Modules\AgentConf\Lib;

class Xlsx {

	const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

	/** @var array [zip 안 경로 => 내용] */
	private $files;

	/** @var string[] 공유 문자열 */
	private $shared = [];

	/** @var array [시트이름 => zip 안 경로] (엑셀 순서대로) */
	private $sheets = [];

	/** @var \DOMDocument[] 고친 시트 [경로 => DOM] */
	private $dirty = [];

	public function __construct(string $bin) {
		$this->files = SimpleZip::read($bin);

		if (!isset($this->files['xl/workbook.xml'])) {
			throw new \RuntimeException('엑셀(xlsx) 파일이 아닙니다. (xl/workbook.xml 없음)');
		}

		$this->loadSharedStrings();
		$this->loadSheets();
	}

	public function getSheetNames(): array {
		return array_keys($this->sheets);
	}

	/**
	 * 시트의 모든 칸을 [행번호 => [열글자 => 값]] 으로 돌려준다.
	 */
	public function getRows(string $sheet): array {
		$xp = $this->xpath($this->sheetDom($sheet));
		$rows = [];

		foreach ($xp->query('//m:sheetData/m:row') as $row) {
			$r = (int) $row->getAttribute('r');
			foreach ($xp->query('m:c', $row) as $c) {
				[$col, $rr] = self::splitRef($c->getAttribute('r'));
				$rows[$rr ?: $r][$col] = $this->cellValue($xp, $c);
			}
		}

		ksort($rows);

		return $rows;
	}

	/**
	 * 숨긴 행 번호 (필터로 가려진 행, 행 숨기기 모두 <row hidden="1"> 로 저장된다).
	 *
	 * @return array [행번호 => true]
	 */
	public function getHiddenRows(string $sheet): array {
		$xp = $this->xpath($this->sheetDom($sheet));
		$hidden = [];

		foreach ($xp->query('//m:sheetData/m:row[@hidden="1" or @hidden="true"]') as $row) {
			$hidden[(int) $row->getAttribute('r')] = true;
		}

		return $hidden;
	}

	/**
	 * 칸 하나에 문자열을 쓴다 (기존 칸이 있으면 서식(s)은 유지하고 값만 바꾼다).
	 */
	public function setCell(string $sheet, string $ref, string $value): void {
		$dom = $this->sheetDom($sheet);
		$xp = $this->xpath($dom);
		[$col, $r] = self::splitRef($ref);
		$col_idx = self::colIndex($col);

		$sheet_data = $xp->query('//m:sheetData')->item(0);
		$row = $xp->query('m:row[@r="'.$r.'"]', $sheet_data)->item(0);

		if ($row === null) {
			$row = $dom->createElementNS(self::NS_MAIN, 'row');
			$row->setAttribute('r', $r);
			$next = null;
			foreach ($xp->query('m:row', $sheet_data) as $other) {
				if ((int) $other->getAttribute('r') > $r) {
					$next = $other;
					break;
				}
			}
			$sheet_data->insertBefore($row, $next);
		}

		$old = null;
		$next = null;
		foreach ($xp->query('m:c', $row) as $c) {
			[$c_col] = self::splitRef($c->getAttribute('r'));
			$idx = self::colIndex($c_col);
			if ($idx == $col_idx) {
				$old = $c;
				break;
			}
			if ($idx > $col_idx) {
				$next = $c;
				break;
			}
		}

		$cell = $dom->createElementNS(self::NS_MAIN, 'c');
		$cell->setAttribute('r', $col.$r);
		if ($old !== null && $old->hasAttribute('s')) {
			$cell->setAttribute('s', $old->getAttribute('s'));
		}
		$cell->setAttribute('t', 'inlineStr');
		$is = $dom->createElementNS(self::NS_MAIN, 'is');
		$t = $dom->createElementNS(self::NS_MAIN, 't');
		$t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
		$t->appendChild($dom->createTextNode($value));
		$is->appendChild($t);
		$cell->appendChild($is);

		if ($old !== null) {
			$row->replaceChild($cell, $old);
		}
		else {
			$row->insertBefore($cell, $next);
		}

		// <row spans="1:15"> 같은 힌트가 있으면 넓혀 준다 (없어도 엑셀은 열린다).
		if ($row->hasAttribute('spans')) {
			[$a, $b] = array_map('intval', explode(':', $row->getAttribute('spans')) + [1 => 0]);
			$row->setAttribute('spans', min($a ?: $col_idx, $col_idx).':'.max($b, $col_idx));
		}

		$this->dirty[$this->sheets[$sheet]] = $dom;
	}

	/**
	 * 고친 내용을 반영한 xlsx 바이트.
	 */
	public function save(): string {
		$files = $this->files;
		foreach ($this->dirty as $path => $dom) {
			$files[$path] = $dom->saveXML();
		}
		// 계산 체인은 엑셀이 다시 만든다. 남겨 두면 "복구" 경고가 날 수 있어 고친 시트가 있으면 뺀다.
		if ($this->dirty && isset($files['xl/calcChain.xml'])) {
			unset($files['xl/calcChain.xml']);
			$files['[Content_Types].xml'] = preg_replace('#<Override[^>]*/xl/calcChain\.xml"[^>]*/>#', '',
				$files['[Content_Types].xml']
			);
			$files['xl/_rels/workbook.xml.rels'] = preg_replace('#<Relationship[^>]*calcChain\.xml"[^>]*/>#', '',
				$files['xl/_rels/workbook.xml.rels']
			);
		}

		return SimpleZip::write($files);
	}

	/**
	 * "AB12" -> ["AB", 12]
	 */
	public static function splitRef(string $ref): array {
		if (!preg_match('/^([A-Z]+)(\d*)$/i', $ref, $m)) {
			return ['', 0];
		}

		return [strtoupper($m[1]), (int) $m[2]];
	}

	/**
	 * "A" -> 1, "O" -> 15, "AA" -> 27
	 */
	public static function colIndex(string $col): int {
		$n = 0;
		foreach (str_split(strtoupper($col)) as $ch) {
			$n = $n * 26 + (ord($ch) - 64);
		}

		return $n;
	}

	public static function colLetter(int $idx): string {
		$s = '';
		while ($idx > 0) {
			$m = ($idx - 1) % 26;
			$s = chr(65 + $m).$s;
			$idx = intdiv($idx - $m - 1, 26);
		}

		return $s;
	}

	private function loadSharedStrings(): void {
		if (!isset($this->files['xl/sharedStrings.xml'])) {
			return;
		}
		$dom = self::dom($this->files['xl/sharedStrings.xml']);
		$xp = $this->xpath($dom);
		foreach ($xp->query('/m:sst/m:si') as $si) {
			$text = '';
			// 서식 있는 글자(<r><t>)는 이어 붙이고, 윗주(<rPh>)는 뺀다.
			foreach ($xp->query('m:t | m:r/m:t', $si) as $t) {
				$text .= $t->textContent;
			}
			$this->shared[] = $text;
		}
	}

	private function loadSheets(): void {
		$rels = [];
		if (isset($this->files['xl/_rels/workbook.xml.rels'])) {
			$rdom = self::dom($this->files['xl/_rels/workbook.xml.rels']);
			foreach ($rdom->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship') as $rel) {
				$target = $rel->getAttribute('Target');
				$target = ($target[0] === '/') ? ltrim($target, '/') : 'xl/'.$target;
				$rels[$rel->getAttribute('Id')] = $target;
			}
		}

		$wdom = self::dom($this->files['xl/workbook.xml']);
		foreach ($wdom->getElementsByTagNameNS(self::NS_MAIN, 'sheet') as $sheet) {
			$rid = $sheet->getAttributeNS(self::NS_REL, 'id');
			if (isset($rels[$rid]) && isset($this->files[$rels[$rid]])) {
				$this->sheets[$sheet->getAttribute('name')] = $rels[$rid];
			}
		}
	}

	private function sheetDom(string $sheet): \DOMDocument {
		if (!isset($this->sheets[$sheet])) {
			throw new \RuntimeException('시트가 없습니다: '.$sheet);
		}
		$path = $this->sheets[$sheet];

		// 읽기만 한 시트는 저장할 때 원본 바이트 그대로 둔다 (저장 대상은 setCell 로 고친 시트만).
		if (!isset($this->doms[$path])) {
			$this->doms[$path] = self::dom($this->files[$path]);
		}

		return $this->doms[$path];
	}

	/** @var \DOMDocument[] 연 시트 [경로 => DOM] */
	private $doms = [];

	private function cellValue(\DOMXPath $xp, \DOMElement $c): string {
		$type = $c->getAttribute('t');

		if ($type === 'inlineStr') {
			$text = '';
			foreach ($xp->query('m:is/m:t | m:is/m:r/m:t', $c) as $t) {
				$text .= $t->textContent;
			}

			return $text;
		}

		$v = $xp->query('m:v', $c)->item(0);
		$v = ($v === null) ? '' : $v->textContent;

		if ($type === 's') {
			return $this->shared[(int) $v] ?? '';
		}
		if ($type === 'b') {
			return $v ? 'TRUE' : 'FALSE';
		}

		return $v;
	}

	private static function dom(string $xml): \DOMDocument {
		$dom = new \DOMDocument();
		$dom->preserveWhiteSpace = true;
		if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) {
			throw new \RuntimeException('엑셀 내부 XML 을 읽지 못했습니다.');
		}

		return $dom;
	}

	private function xpath(\DOMDocument $dom): \DOMXPath {
		$xp = new \DOMXPath($dom);
		$xp->registerNamespace('m', self::NS_MAIN);

		return $xp;
	}
}
