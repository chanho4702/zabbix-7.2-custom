<?php
/**
 * 결과 엑셀 다운로드: 올린 원본에 변경여부 칸만 채워서 내려준다 (행별 마지막 결과).
 * type=csv 이면 하단 조회 결과를 CSV 로 내려준다.
 */

namespace Modules\AgentConf\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;
use Modules\AgentConf\Lib\AgentConfService;
use Modules\AgentConf\Lib\Store;

require_once dirname(__DIR__).'/lib/SimpleZip.php';
require_once dirname(__DIR__).'/lib/Xlsx.php';
require_once dirname(__DIR__).'/lib/Store.php';
require_once dirname(__DIR__).'/lib/AgentConfService.php';
require_once __DIR__.'/AgentConfView.php';

class AgentConfDownload extends CController {

	protected function init() {
		$this->disableSIDValidation();
	}

	protected function checkInput() {
		$ret = $this->validateInput([
			'runid' => 'string',
			'type' => 'in xlsx,csv',
			'filter_runid' => 'string',
			'filter_name' => 'string',
			'filter_os' => 'string',
			'filter_result' => 'string',
			'filter_from' => 'string',
			'filter_to' => 'string',
			'filter_latest' => 'in 0,1'
		]);

		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions() {
		return ($this->getUserType() == USER_TYPE_SUPER_ADMIN);
	}

	protected function doAction() {
		$conf = AgentConfService::loadConfig();
		$store = Store::fromConfig($conf);

		if ($this->getInput('type', 'xlsx') === 'csv') {
			$this->sendCsv($store, $conf);
		}
		else {
			$runid = $this->getInput('runid', '');
			if (!$store->hasRun($runid)) {
				$this->setResponse(new CControllerResponseFatal());

				return;
			}

			$meta = $store->getMeta($runid);
			$bin = (new AgentConfService($conf))->buildResultExcel($store->getSource($runid), $meta['sheets'],
				$store->getLatestResults($runid)
			);

			$name = preg_replace('/\.xlsx$/i', '', $meta['filename']).'_결과_'.date('Ymd_His').'.xlsx';
			$this->send($bin, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		}

		$this->setResponse(new CControllerResponseData([]));
	}

	private function sendCsv(Store $store, array $conf): void {
		$filter = AgentConfView::readFilter($this);
		$rows = $store->search($filter, $conf['search_limit']);

		$fp = fopen('php://temp', 'w+');
		fwrite($fp, "\xEF\xBB\xBF");
		fputcsv($fp, ['실행시각', '업로드 파일', '시트', '행', 'OS', '이름', 'Zabbix 호스트', '변경여부', '실패 사유',
			'확인값(Server/ServerActive)', '확인 IP', '적용 스크립트', '확인 스크립트', '재시작 스크립트', '재시작 결과', '실행자'
		]);
		foreach ($rows as $r) {
			fputcsv($fp, [date('Y-m-d H:i:s', $r['clock']), $r['filename'], $r['sheet'], $r['row'],
				AgentConfService::OS_LIST[$r['os']] ?? $r['os'], $r['name'], $r['host'], $r['result'], $r['reason'],
				$r['value'], $r['ip'], $r['scripts']['apply'], $r['scripts']['check'], $r['scripts']['restart'],
				$r['restart_out'], $r['user']
			]);
		}
		rewind($fp);
		$this->send(stream_get_contents($fp), 'agentconf_조회_'.date('Ymd_His').'.csv', 'text/csv; charset=UTF-8');
	}

	private function send(string $bin, string $filename, string $type): void {
		header('Content-Type: '.$type);
		header('Content-Disposition: attachment; filename="'.rawurlencode($filename).'"; filename*=UTF-8\'\''
			.rawurlencode($filename)
		);
		header('Content-Length: '.strlen($bin));
		header('Cache-Control: no-cache, must-revalidate');
		echo $bin;
	}
}
