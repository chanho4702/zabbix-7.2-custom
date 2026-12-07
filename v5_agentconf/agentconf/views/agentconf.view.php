<?php
/**
 * 에이전트 설정 일괄 변경 화면 (Zabbix 5.0 화면 모양).
 *
 * @var CView $this
 * @var array $data
 */

use Modules\AgentConf\Lib\AgentConfService;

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
		'restart' => '재기동 안 함'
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
		$c['O'] = ($c['O'] ?? 0) + ($t['overall'] === 'O' ? 1 : 0);
		$c['X'] = ($c['X'] ?? 0) + ($t['overall'] === 'X' ? 1 : 0);
		unset($c);
	}

	$script_table = (new CTableInfo())
		->setHeader(['실행', 'OS', '대상 / 매칭', '적용 스크립트', '확인 스크립트 (재기동 응답 확인에도 씀)',
			'재기동 스크립트 (설정 O 일 때만)', '결과 (O / X)'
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
		->addRow('실행 작업', [
			(new CRadioButtonList('mode', 'full'))
				->addValue('전체', 'full')
				->addValue('적용 + 확인', 'patch')
				->addValue('적용만', 'apply')
				->addValue('확인만', 'check')
				->addValue('재기동만', 'restart')
				->addValue('재기동 응답 확인만', 'verify')
				->setModern(true)
				->setId('agentconf-mode'),
			(new CDiv(''))->setId('agentconf-mode-help')->addClass(ZBX_STYLE_GREY)->addClass('agentconf-help')
		])
		->addRow('재기동 안전장치', (new CSpan(
			'재기동 요청 뒤 '.implode(', ', array_map(function ($os, $sec) use ($os_list) {
				return ($os_list[$os] ?? $os).' '.$sec.'초';
			}, array_keys($conf['restart']['delay']), $conf['restart']['delay']))
			.' 지나서 응답 확인 (최대 '.$conf['restart']['verify_retry'].'번, '.$conf['restart']['verify_interval'].'초 간격). '
			.'응답 확인 전 재기동은 동시에 '.$conf['restart']['max_pending'].'대까지만. '
			.'재기동 실패가 연속 '.$conf['restart']['stop_after_fail'].'건이면 남은 재기동 자동 중지.'
		))->addClass(ZBX_STYLE_GREY))
		->addRow('실행 대상', [
			(new CRadioButtonList('target', 'checked'))
				->addValue('3번 목록에서 체크한 호스트', 'checked')
				->addValue('3번 목록에 보이는(필터된) 호스트 전체', 'visible')
				->setModern(true)
				->setId('agentconf-target'),
			(new CDiv())->addClass(ZBX_STYLE_FORM_INPUT_MARGIN),
			(new CSpan(''))->setId('agentconf-target-count')->addClass(ZBX_STYLE_GREY)
		])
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

	$rst_style = ['O' => ZBX_STYLE_GREEN, 'X' => ZBX_STYLE_RED, 'pending' => ZBX_STYLE_ORANGE,
		'unknown' => ZBX_STYLE_ORANGE, '' => ZBX_STYLE_GREY
	];

	$target_table = (new CTableInfo())
		->setId('agentconf-targets')
		->setHeader([
			(new CColHeader((new CCheckBox('all_targets'))->setId('agentconf-check-all')))
				->addClass(ZBX_STYLE_CELL_WIDTH),
			'시트', '행', '이름', 'Zabbix 호스트', '에이전트', 'Zabbix 인터페이스', '상태',
			'설정 변경', '재기동', '변경된 값 / 사유', '마지막 실행'
		]);

	foreach ($data['targets'] as $t) {
		$st = $t['state'];
		$state = $agent_state[$t['available']] ?? $agent_state[HOST_AVAILABLE_UNKNOWN];

		$row = new CRow([
			(new CCheckBox('targets[]', $t['key']))->addClass('js-target-check'),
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
			$t['zbx_ip'],
			$t['status'],
			(new CCol($st['cfg'] !== '' ? $st['cfg'] : '미실행'))
				->addClass('js-cfg')
				->addClass($st['cfg'] === 'O' ? ZBX_STYLE_GREEN : ($st['cfg'] === 'X' ? ZBX_STYLE_RED : ZBX_STYLE_GREY))
				->addClass(ZBX_STYLE_NOWRAP),
			(new CCol(AgentConfService::RST_LABEL[$st['rst']]))
				->addClass('js-rst')
				->addClass($rst_style[$st['rst']])
				->addClass(ZBX_STYLE_NOWRAP),
			(new CCol($t['detail']))->addClass('js-detail')->addClass('agentconf-detail'),
			(new CCol($st['clock'] ? date('m-d H:i:s', $st['clock']) : ''))->addClass('js-clock')->addClass(ZBX_STYLE_NOWRAP)
		]);
		$row
			->setAttribute('data-key', $t['key'])
			->setAttribute('data-os', $t['os'])
			->setAttribute('data-hostid', $t['hostid'])
			->setAttribute('data-avail', $t['hostid'] ? $t['available'] : 'none')
			->setAttribute('data-search', mb_strtolower($t['name'].' '.$t['host'].' '.$t['zbx_ip'].' '.$t['iface']))
			->setAttribute('data-cfg', $st['cfg'])
			->setAttribute('data-rst', $st['rst'])
			->setAttribute('data-rst-clock', $st['rst_clock'])
			->setAttribute('data-rst-req', !empty($st['rst_req']) ? 1 : 0)
			->setAttribute('data-overall', $t['overall']);
		$target_table->addRow($row);
	}

	// 목록 필터 (화면 안에서만 거름, 서버에 다시 묻지 않음)
	$tf_os = (new CComboBox('tf_os', ''))->setId('agentconf-tf-os');
	$tf_os->addItem('', _('All'));
	foreach ($os_list as $os => $label) {
		$tf_os->addItem($os, $label);
	}
	$tf_cfg = (new CComboBox('tf_cfg', ''))->setId('agentconf-tf-cfg');
	foreach (['' => _('All'), 'O' => 'O', 'X' => 'X', 'none' => '미실행'] as $v => $l) {
		$tf_cfg->addItem($v, $l);
	}
	$tf_rst = (new CComboBox('tf_rst', ''))->setId('agentconf-tf-rst');
	foreach (['' => _('All'), 'O' => 'O', 'X' => 'X', 'pending' => '요청됨 (확인 전/못 함)', 'none' => '미실행'] as $v => $l) {
		$tf_rst->addItem($v, $l);
	}
	$tf_avail = (new CComboBox('tf_avail', ''))->setId('agentconf-tf-avail');
	foreach (['' => _('All'), HOST_AVAILABLE_TRUE => '사용 가능', HOST_AVAILABLE_FALSE => '응답 없음',
			HOST_AVAILABLE_UNKNOWN => _('Unknown'), 'none' => 'Zabbix 에 없음'] as $v => $l) {
		$tf_avail->addItem($v, $l);
	}

	$target_filter = (new CDiv([
		'이름/호스트/IP ', (new CTextBox('tf_text', ''))->setId('agentconf-tf-text')->setWidth(180), '  ',
		'OS ', $tf_os, '  ',
		'설정 변경 ', $tf_cfg, '  ',
		'재기동 ', $tf_rst, '  ',
		'에이전트 ', $tf_avail, '  ',
		(new CSimpleButton('실패(X)만'))->setId('agentconf-tf-fail')->addClass(ZBX_STYLE_BTN_ALT), ' ',
		(new CSimpleButton('필터 지우기'))->setId('agentconf-tf-reset')->addClass(ZBX_STYLE_BTN_ALT), '  ',
		(new CSimpleButton('보이는 것 모두 체크'))->setId('agentconf-check-visible')->addClass(ZBX_STYLE_BTN_ALT), ' ',
		(new CSimpleButton('체크 해제'))->setId('agentconf-uncheck')->addClass(ZBX_STYLE_BTN_ALT), '  ',
		(new CSpan(''))->setId('agentconf-tf-count')->addClass(ZBX_STYLE_GREY)
	]))->addClass('agentconf-tfilter');

	$top->addItem((new CTag('h4', true, '3. 대상 목록 ('.count($data['targets']).'건)'))->addClass('agentconf-h'));
	$top->addItem($target_filter);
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
		->addRow('설정 변경', (new CRadioButtonList('filter_cfg', $f['cfg']))
			->addValue(_('All'), '')
			->addValue('O', 'O')
			->addValue('X', 'X')
			->addValue('미실행', 'none')
			->setModern(true)
		)
		->addRow('재기동', (new CRadioButtonList('filter_restart', $f['rst']))
			->addValue(_('All'), '')
			->addValue('O', 'O')
			->addValue('X', 'X')
			->addValue('요청됨', 'pending')
			->addValue('미실행', 'none')
			->setModern(true)
		)
		->addRow('실행 기간', [
			(new CTextBox('filter_from', $f['from_str']))->setAttribute('type', 'date')->setWidth(140),
			' ~ ',
			(new CTextBox('filter_to', $f['to_str']))->setAttribute('type', 'date')->setWidth(140)
		])
		->addRow('표시', (new CRadioButtonList('filter_latest', (int) $f['latest']))
			->addValue('호스트별 현재 상태', 1)
			->addValue('단계별 실행 기록(로그)', 0)
			->setModern(true)
		)
]))->addClass('agentconf-filter-cols');

$csv_url = (new CUrl('zabbix.php'))
	->setArgument('action', 'agentconf.download')
	->setArgument('type', 'csv')
	->setArgument('filter_runid', $f['runid'])
	->setArgument('filter_name', $f['name'])
	->setArgument('filter_os', $f['os'])
	->setArgument('filter_cfg', $f['cfg'])
	->setArgument('filter_restart', $f['rst'])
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

$ox = function ($v) {
	if ($v === null || $v === '') {
		return (new CSpan('-'))->addClass(ZBX_STYLE_GREY);
	}

	return (new CSpan(AgentConfService::RST_LABEL[$v] ?? $v))
		->addClass($v === 'O' ? ZBX_STYLE_GREEN : ($v === 'X' ? ZBX_STYLE_RED : ZBX_STYLE_ORANGE));
};

$result_table = (new CTableInfo())
	->setHeader(['시각', '업로드 파일', 'OS', '이름', 'Zabbix 호스트', '단계', '설정 변경', '재기동', '변경된 값',
		'사유', '출력', '실행자'
	]);

foreach ($data['rows'] as $r) {
	$is_state = ($r['kind'] === 'state');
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
		$is_state
			? (new CSpan('현재 상태'))->addClass(ZBX_STYLE_GREY)
			: [(AgentConfService::STEP_LABEL[$r['step']] ?? $r['step']).' #'.$r['scriptid'].' ',
				(new CSpan($r['ok'] ? '성공' : '실패'))->addClass($r['ok'] ? ZBX_STYLE_GREEN : ZBX_STYLE_RED)
			],
		$ox($r['cfg']),
		$ox($r['rst']),
		(new CCol($r['value']))->addClass('agentconf-detail'),
		(new CCol($r['reason']))->addClass('agentconf-detail')->addClass(ZBX_STYLE_RED),
		(new CCol(mb_substr((string) $r['out'], 0, 300)))->addClass('agentconf-detail')->addClass('agentconf-out'),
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
	'restart' => $conf['restart'],
	'scripts' => array_map(function ($s) {
		return ['name' => $s['name'], 'command' => $s['command']];
	}, $scripts)
]);
