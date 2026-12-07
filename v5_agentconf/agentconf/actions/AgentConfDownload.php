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
			'filter_cfg' => 'string',
			'filter_restart' => 'string',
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
				$store->getStates($runid)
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
		fputcsv($fp, ['실행시각', '업로드 파일', '구분', 'OS', '이름', 'Zabbix 호스트', '단계', '스크립트', '단계 결과',
			'설정 변경', '재기동', '변경여부(엑셀)', '변경된 값(Server/ServerActive)', '사유', '출력', '실행자'
		]);
		foreach ($rows as $r) {
			$state = ($r['kind'] === 'state');
			fputcsv($fp, [date('Y-m-d H:i:s', $r['clock']), $r['filename'], $state ? '현재 상태' : '실행 기록',
				AgentConfService::OS_LIST[$r['os']] ?? $r['os'], $r['name'], $r['host'],
				$state ? '' : (AgentConfService::STEP_LABEL[$r['step']] ?? $r['step']),
				$state ? '' : $r['scriptid'],
				$state ? '' : ($r['ok'] ? '성공' : '실패'),
				(string) $r['cfg'],
				$r['rst'] === null ? '' : AgentConfService::RST_LABEL[$r['rst']],
				$state ? AgentConfService::cellText(['cfg' => $r['cfg'], 'rst' => $r['rst'],
					'cfg_reason' => $r['cfg_reason'], 'rst_reason' => $r['rst_reason']]) : '',
				$r['value'], $r['reason'], $r['out'], $r['user']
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
