<?php
/**
 * 에이전트 설정 일괄 변경 화면 (Zabbix 5.0 화면 모양).
 *
 * @var CView $this
 * @var array $data
 */

$os_list = $data['os_list'];
$scripts = $data['scripts'];
$conf = $data['conf'];

$script_label = function (array $s): string {
	return $s['scriptid'].' - '.$s['name'];
};

/**
 * OS/역할별 스크립트 콤보.
 */
$script_combo = function (string $os, string $role) use ($scripts, $conf, $script_label): CComboBox {
	$empty = [
		'apply' => '선택 안 함',
		'check' => '없음 (적용 출력으로 판정)',
		'restart' => '재시작 안 함'
	];
	$combo = (new CComboBox('script_'.$os.'_'.$role, (int) ($conf['scripts'][$os][$role] ?? 0)))
		->setAttribute('data-os', $os)
		->setAttribute('data-role', $role)
		->addClass('js-agentconf-script')
		->setWidth(280);
	$combo->addItem(0, $empty[$role]);
	foreach ($scripts as $id => $s) {
		$combo->addItem($id, $script_label($s));
	}

	return $combo;
};

$widget = (new CWidget())->setTitle('에이전트 설정 일괄 변경');

if ($data['store_error'] !== null) {
	$widget->addItem(makeMessageBox(false, [['message' => $data['store_error']]], '저장 폴더 오류', false));
}

/*
 * 1. 엑셀 업로드
 */
$upload_form = (new CForm('post', (new CUrl('zabbix.php'))->setArgument('action', 'agentconf.upload')->getUrl(),
	'multipart/form-data'
))
	->setName('agentconf_upload')
	->setId('agentconf-upload');

$run_combo = (new CComboBox('runid', $data['runid'],
	'location.href = "zabbix.php?action=agentconf.view&runid=" + encodeURIComponent(this.value);'
))->setWidth(ZBX_TEXTAREA_BIG_WIDTH);
$run_combo->addItem('', '— 새로 올리거나 이전 업로드 선택 —');
foreach ($data['runs'] as $rid => $m) {
	$run_combo->addItem($rid, date('Y-m-d H:i', $m['created']).'  '.$m['filename'].'  ('.$m['total'].'건, '
		.$m['user'].')'
	);
}

$upload_list = (new CFormList())
	->addRow('엑셀 파일', [
		(new CFile('xlsx_file'))->setAttribute('accept', '.xlsx'),
		(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
		new CSubmit('upload', '업로드')
	])
	->addRow('', (new CSpan('시트 이름에 Linux / AIX / Windows 가 들어간 시트만 읽습니다. 머리글 "'
		.$conf['excel']['name_header'].'" 열의 값을 Zabbix 호스트 이름(없으면 보이는 이름)과 맞춥니다. 결과는 "'
		.$conf['excel']['result_header'].'" 열에 씁니다.'
	))->addClass(ZBX_STYLE_GREY))
	->addRow('이전 업로드', $run_combo);

$upload_form->addItem($upload_list);

$top = (new CDiv())->addClass('agentconf-section');
$top->addItem((new CTag('h4', true, '1. 적용 대상 엑셀'))->addClass('agentconf-h'));
$top->addItem($upload_form);

if ($data['runid'] !== '') {
	/*
	 * 2. OS 별 스크립트 선택 + 실행
	 */
	$counts = [];
	foreach ($data['targets'] as $t) {
		$c = &$counts[$t['os']];
		$c['total'] = ($c['total'] ?? 0) + 1;
		$c['matched'] = ($c['matched'] ?? 0) + ($t['hostid'] ? 1 : 0);
		$c['O'] = ($c['O'] ?? 0) + (($t['last']['result'] ?? '') === 'O' ? 1 : 0);
		$c['X'] = ($c['X'] ?? 0) + (($t['last']['result'] ?? '') === 'X' ? 1 : 0);
		unset($c);
	}

	$script_table = (new CTableInfo())
		->setHeader(['실행', 'OS', '대상 / 매칭', '적용 스크립트', '확인 스크립트', '재시작 스크립트 (O 일 때만)',
			'완료 (O / X)'
		]);

	foreach ($os_list as $os => $label) {
		$c = $counts[$os] ?? ['total' => 0, 'matched' => 0, 'O' => 0, 'X' => 0];
		$script_table->addRow([
			(new CCheckBox('run_'.$os))
				->setChecked($c['total'] > 0)
				->setEnabled($c['total'] > 0)
				->setAttribute('data-os', $os)
				->addClass('js-agentconf-run-os'),
			(new CSpan($label))->addClass(ZBX_STYLE_NOWRAP),
			(new CSpan($c['total'].' / '.$c['matched']))
				->addClass(($c['total'] != $c['matched']) ? ZBX_STYLE_ORANGE : null),
			$script_combo($os, 'apply'),
			$script_combo($os, 'check'),
			$script_combo($os, 'restart'),
			[
				(new CSpan($c['O']))->addClass(ZBX_STYLE_GREEN)->setId('agentconf-cnt-o-'.$os), ' / ',
				(new CSpan($c['X']))->addClass(ZBX_STYLE_RED)->setId('agentconf-cnt-x-'.$os)
			]
		]);
	}

	$preview = (new CPre(''))
		->setId('agentconf-preview')
		->addClass('agentconf-preview')
		->addStyle('display: none;');

	$exec_form = (new CForm('post'))
		->setName('agentconf_exec')
		->setId('agentconf-exec')
		->addVar('runid', $data['runid']);

	$exec_list = (new CFormList())
		->addRow('업로드', (new CSpan($data['meta']['filename'].'  ('.date('Y-m-d H:i:s', $data['meta']['created'])
			.', '.$data['meta']['user'].')'))->addClass(ZBX_STYLE_NOWRAP)
		)
		->addRow('OS 별 스크립트', [$script_table, $preview])
		->addRow((new CLabel('새 서버 IP (판정 기준)', 'agentconf-ip'))->setAsteriskMark(), [
			(new CTextBox('new_ip', $conf['new_ip']))
				->setWidth(ZBX_TEXTAREA_SMALL_WIDTH)
				->setId('agentconf-ip')
				->setAttribute('aria-required', 'true'),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CSpan('확인 결과의 Server= / ServerActive= 줄에 이 IP 가 모두 있으면 O, 없으면 X. 적용 스크립트가 추가하는 IP 와 같게 입력'))
				->addClass(ZBX_STYLE_GREY)
		])
		->addRow('동시 실행 수', [
			(new CNumericBox('concurrency', $conf['concurrency'], 2))
				->setWidth(ZBX_TEXTAREA_NUMERIC_STANDARD_WIDTH)
				->setId('agentconf-concurrency'),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CSpan('1~10. Zabbix 서버 StartTrappers(기본 5)보다 작게. trapper 는 에이전트 데이터 수신에도 쓰인다.'))
				->addClass(ZBX_STYLE_GREY)
		])
		->addRow('응답 없는 에이전트', [
			(new CCheckBox('skip_unavailable'))->setChecked(true)->setId('agentconf-skip-unavailable'),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CSpan('Zabbix 에서 에이전트가 "응답 없음"인 호스트는 실행하지 않고 X 로 기록 (서버 부하 방지)'))
				->addClass(ZBX_STYLE_GREY)
		])
		->addRow('실행 범위', (new CRadioButtonList('scope', 'todo'))
			->addValue('미실행 + 실패(X)만', 'todo')
			->addValue('전체 다시', 'all')
			->setModern(true)
			->setId('agentconf-scope')
		)
		->addRow('', [
			(new CSimpleButton('실행'))->setId('agentconf-start'),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CSimpleButton('중지'))->setId('agentconf-stop')->addClass(ZBX_STYLE_BTN_ALT)->setEnabled(false),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CLink('결과 엑셀 다운로드', (new CUrl('zabbix.php'))
				->setArgument('action', 'agentconf.download')
				->setArgument('runid', $data['runid'])
				->getUrl()
			))->addClass(ZBX_STYLE_BTN_ALT)->addClass('agentconf-btn-link')->setId('agentconf-download')
		])
		->addRow('진행', [
			(new CDiv((new CDiv())->setId('agentconf-bar')->addClass('agentconf-bar')))->addClass('agentconf-progress'),
			(new CSpan(''))->setId('agentconf-progress-text')
		]);

	$exec_form->addItem($exec_list);

	$top->addItem((new CTag('h4', true, '2. 스크립트 선택 및 실행'))->addClass('agentconf-h'));
	$top->addItem($exec_form);

	/*
	 * 3. 대상 목록
	 */
	$agent_state = [
		HOST_AVAILABLE_UNKNOWN => [_('Unknown'), ZBX_STYLE_GREY],
		HOST_AVAILABLE_TRUE => ['사용 가능', ZBX_STYLE_GREEN],
		HOST_AVAILABLE_FALSE => ['응답 없음', ZBX_STYLE_RED]
	];

	$target_table = (new CTableInfo())
		->setId('agentconf-targets')
		->setHeader(['시트', '행', '이름', 'Zabbix 호스트', '에이전트', '엑셀 인터페이스', 'Zabbix 인터페이스', '상태',
			'변경여부', '변경된 값 / 실패 사유'
		]);

	foreach ($data['targets'] as $t) {
		$last = $t['last'];
		$state = $agent_state[$t['available']] ?? $agent_state[HOST_AVAILABLE_UNKNOWN];

		$row = new CRow([
			$t['sheet'],
			$t['row'],
			(new CSpan($t['name']))->addClass(ZBX_STYLE_NOWRAP),
			$t['hostid']
				? (new CLink($t['host'], (new CUrl('hosts.php'))
					->setArgument('form', 'update')
					->setArgument('hostid', $t['hostid'])
					->getUrl()
				))->setTarget('_blank')
				: (new CSpan('없음'))->addClass(ZBX_STYLE_RED),
			$t['hostid'] ? (new CSpan($state[0]))->addClass($state[1]) : '',
			$t['iface'],
			$t['zbx_ip'],
			$t['status'],
			(new CCol($last ? $last['result'] : ''))
				->addClass('js-result')
				->addClass($last ? ($last['result'] === 'O' ? ZBX_STYLE_GREEN : ZBX_STYLE_RED) : null)
				->addClass(ZBX_STYLE_NOWRAP),
			(new CCol($last ? ($last['result'] === 'O' ? $last['value'].($last['reason'] !== '' ? ' / '.$last['reason'] : '')
				: $last['reason']) : ''
			))->addClass('js-detail')->addClass('agentconf-detail')
		]);
		$row
			->setAttribute('data-key', $t['key'])
			->setAttribute('data-os', $t['os'])
			->setAttribute('data-hostid', $t['hostid'])
			->setAttribute('data-result', $last ? $last['result'] : '');
		$target_table->addRow($row);
	}

	$top->addItem((new CTag('h4', true, '3. 대상 목록 ('.count($data['targets']).'건)'))->addClass('agentconf-h'));
	$top->addItem((new CDiv($target_table))->addClass('agentconf-scroll'));
}

$widget->addItem($top);

/*
 * 4. 하단: 실행 결과 조회
 */
$f = $data['filter'];
$filter_url = (new CUrl('zabbix.php'))->setArgument('action', 'agentconf.view');

$filter_run = (new CComboBox('filter_runid', $f['runid']))->setWidth(ZBX_TEXTAREA_MEDIUM_WIDTH);
$filter_run->addItem('', _('All'));
foreach ($data['runs'] as $rid => $m) {
	$filter_run->addItem($rid, date('Y-m-d H:i', $m['created']).' '.$m['filename']);
}

$filter_os = new CComboBox('filter_os', $f['os']);
$filter_os->addItem('', _('All'));
foreach ($os_list as $os => $label) {
	$filter_os->addItem($os, $label);
}

$filter_form = (new CForm('get'))
	->setName('agentconf_filter')
	->addVar('action', 'agentconf.view')
	->addVar('runid', $data['runid']);

$filter_cols = (new CDiv([
	(new CFormList())
		->addRow('호스트 / 이름', (new CTextBox('filter_name', $f['name']))->setWidth(ZBX_TEXTAREA_FILTER_SMALL_WIDTH))
		->addRow('OS', $filter_os)
		->addRow('업로드 파일', $filter_run),
	(new CFormList())
		->addRow('변경여부', (new CRadioButtonList('filter_result', $f['result']))
			->addValue(_('All'), '')
			->addValue('O (변경됨)', 'O')
			->addValue('X (실패)', 'X')
			->setModern(true)
		)
		->addRow('실행 기간', [
			(new CTextBox('filter_from', $f['from_str']))->setAttribute('type', 'date')->setWidth(140),
			' ~ ',
			(new CTextBox('filter_to', $f['to_str']))->setAttribute('type', 'date')->setWidth(140)
		])
		->addRow('표시', (new CRadioButtonList('filter_latest', (int) $f['latest']))
			->addValue('호스트별 마지막 결과', 1)
			->addValue('전체 실행 이력(로그)', 0)
			->setModern(true)
		)
]))->addClass('agentconf-filter-cols');

$csv_url = (new CUrl('zabbix.php'))
	->setArgument('action', 'agentconf.download')
	->setArgument('type', 'csv')
	->setArgument('filter_runid', $f['runid'])
	->setArgument('filter_name', $f['name'])
	->setArgument('filter_os', $f['os'])
	->setArgument('filter_result', $f['result'])
	->setArgument('filter_from', $f['from_str'])
	->setArgument('filter_to', $f['to_str'])
	->setArgument('filter_latest', (int) $f['latest']);

$filter_form->addItem([
	$filter_cols,
	(new CDiv([
		(new CSubmit('filter_set', _('Apply')))->setAttribute('value', 1),
		(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
		(new CRedirectButton(_('Reset'), (new CUrl('zabbix.php'))
			->setArgument('action', 'agentconf.view')
			->setArgument('runid', $data['runid'] !== '' ? $data['runid'] : null)
			->setArgument('filter_rst', 1)
			->getUrl()
		))->addClass(ZBX_STYLE_BTN_ALT),
		(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
		(new CLink('조회 결과 CSV', $csv_url->getUrl()))->addClass(ZBX_STYLE_BTN_ALT)->addClass('agentconf-btn-link')
	]))->addClass('agentconf-filter-buttons')
]);

$result_table = (new CTableInfo())
	->setHeader(['실행시각', '업로드 파일', 'OS', '이름', 'Zabbix 호스트', '변경여부', '변경된 값 (확인 결과)',
		'실패 사유', '재시작', '실행자'
	]);

foreach ($data['rows'] as $r) {
	$result_table->addRow([
		(new CSpan(date('Y-m-d H:i:s', $r['clock'])))->addClass(ZBX_STYLE_NOWRAP),
		(new CLink($r['filename'], (new CUrl('zabbix.php'))
			->setArgument('action', 'agentconf.view')
			->setArgument('runid', $r['runid'])
			->getUrl()
		)),
		$os_list[$r['os']] ?? $r['os'],
		(new CSpan($r['name']))->addClass(ZBX_STYLE_NOWRAP),
		$r['host'],
		(new CSpan($r['result']))->addClass($r['result'] === 'O' ? ZBX_STYLE_GREEN : ZBX_STYLE_RED),
		(new CCol($r['value']))->addClass('agentconf-detail'),
		(new CCol($r['reason']))->addClass('agentconf-detail')->addClass(ZBX_STYLE_RED),
		(new CCol($r['restart_out']))->addClass('agentconf-detail'),
		$r['user']
	]);
}

$bottom = (new CDiv())->addClass('agentconf-section');
$bottom->addItem((new CTag('h4', true, [
	'4. 변경 결과 조회  ',
	(new CSpan('O '.$data['counts']['O']))->addClass(ZBX_STYLE_GREEN), ' / ',
	(new CSpan('X '.$data['counts']['X']))->addClass(ZBX_STYLE_RED)
]))->addClass('agentconf-h'));
$bottom->addItem((new CDiv($filter_form))->addClass('agentconf-filter'));
$bottom->addItem([$result_table, $data['paging']]);

$widget->addItem($bottom);

$widget->show();

$this->includeJsFile('agentconf.view.js.php', [
	'runid' => $data['runid'],
	'scripts' => array_map(function ($s) {
		return ['name' => $s['name'], 'command' => $s['command']];
	}, $scripts)
]);
