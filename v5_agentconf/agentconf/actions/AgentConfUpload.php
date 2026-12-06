<?php
/**
 * 엑셀 업로드: 시트별 이름을 읽고 Zabbix 호스트와 맞춘 뒤 저장, 화면으로 돌아간다.
 */

namespace Modules\AgentConf\Actions;

use CController;
use CControllerResponseRedirect;
use CControllerResponseFatal;
use CUrl;
use CWebUser;
use Modules\AgentConf\Lib\AgentConfService;
use Modules\AgentConf\Lib\Store;
use Modules\AgentConf\Lib\Xlsx;

require_once dirname(__DIR__).'/lib/SimpleZip.php';
require_once dirname(__DIR__).'/lib/Xlsx.php';
require_once dirname(__DIR__).'/lib/Store.php';
require_once dirname(__DIR__).'/lib/AgentConfService.php';

class AgentConfUpload extends CController {

	protected function checkInput() {
		$ret = $this->validateInput([]);
		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions() {
		return ($this->getUserType() == USER_TYPE_SUPER_ADMIN);
	}

	protected function doAction() {
		$url = (new CUrl('zabbix.php'))->setArgument('action', 'agentconf.view');
		$response = new CControllerResponseRedirect($url->getUrl());

		try {
			$file = $_FILES['xlsx_file'] ?? null;
			if ($file === null || $file['error'] == UPLOAD_ERR_NO_FILE) {
				throw new \RuntimeException('엑셀 파일을 선택하세요.');
			}
			if ($file['error'] != UPLOAD_ERR_OK) {
				throw new \RuntimeException('파일 업로드 실패 (오류 코드 '.$file['error']
					.', upload_max_filesize/post_max_size 확인).'
				);
			}
			if (!preg_match('/\.xlsx$/i', $file['name'])) {
				throw new \RuntimeException('.xlsx 파일만 올릴 수 있습니다. (.xls 는 엑셀에서 xlsx 로 다시 저장)');
			}

			$conf = AgentConfService::loadConfig();
			$store = Store::fromConfig($conf);
			if (($err = $store->checkWritable()) !== null) {
				throw new \RuntimeException($err);
			}

			$bin = file_get_contents($file['tmp_name']);
			$service = new AgentConfService($conf);
			[$targets, $sheets, $warnings] = $service->parseExcel(new Xlsx($bin));

			if (!$targets) {
				throw new \RuntimeException('읽은 대상이 없습니다. 시트 이름(Linux/AIX/Windows)과 "'
					.$conf['excel']['name_header'].'" 머리글을 확인하세요.'
					.($warnings ? ' '.implode(' ', $warnings) : '')
				);
			}

			$targets = $service->matchHosts($targets);
			$matched = count(array_filter(array_column($targets, 'hostid')));

			$runid = $store->createRun(basename($file['name']), $bin, $targets, [
				'user' => CWebUser::$data['alias'],
				'sheets' => $sheets,
				'total' => count($targets),
				'matched' => $matched
			]);

			$url->setArgument('runid', $runid);
			$response = new CControllerResponseRedirect($url->getUrl());
			$response->setMessageOk('업로드 완료: 대상 '.count($targets).'건, Zabbix 호스트 매칭 '.$matched.'건'
				.($warnings ? ' / '.implode(' ', $warnings) : '')
			);
		}
		catch (\Throwable $e) {
			$response->setMessageError($e->getMessage());
		}

		$this->setResponse($response);
	}
}
