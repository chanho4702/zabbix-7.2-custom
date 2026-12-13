<?php declare(strict_types = 0);
/*
 * 에이전트 업그레이드 화면과 현황판. 여기서는 경고만 그리고, 나머지는 JS 가 그린다.
 *
 * @var CView $this
 * @var array $data
 */

$this->includeJsFile('agentupgrade.view.js.php');

$page = (new CHtmlPage())
	->setTitle($data['board'] ? '에이전트 업그레이드 현황판' : '에이전트 업그레이드')
	->setControls((new CTag('nav', true, (new CList())->addItem($data['board']
		? new CRedirectButton('일괄 업그레이드 화면', 'zabbix.php?action=agentupgrade.view')
		: new CRedirectButton('현황판', 'zabbix.php?action=agentupgrade.board')
	)))->setAttribute('aria-label', '화면 이동'));

if ($data['table_error'] !== null) {
	$page->addItem(makeMessageBox(ZBX_STYLE_MSG_BAD, [['message' => $data['table_error']]], '저장할 표가 없습니다.',
		false, true
	));
}

if ($data['files_warning'] !== null) {
	$page->addItem(makeMessageBox(ZBX_STYLE_MSG_WARNING, [['message' => $data['files_warning']]],
		'패치 파일 설정 확인', true, true
	));
}

if ($data['log_warning'] !== null) {
	$page->addItem(makeMessageBox(ZBX_STYLE_MSG_WARNING, [['message' => $data['log_warning']]], '로그 파일 설정 확인', true, true));
}

$page->addItem((new CDiv())->setId('agentupgrade'));

$page->show();

(new CScriptTag('agentUpgrade.init('.json_encode($data['js'],
	JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
).');'))
	->setOnDocumentReady()
	->show();
