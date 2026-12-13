<?php declare(strict_types = 0);
/*
 * 웹 서버의 로그 파일 내려받기 (최근 5MB).
 */

namespace Modules\AgentUpgrade\Actions;

use CController;
use CControllerResponseData;
use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeLog extends CController {

	private const MAX_BYTES = 5 * 1024 * 1024;

	protected function init(): void {
		$this->disableCsrfValidation();
	}

	protected function checkInput(): bool {
		return true;
	}

	protected function checkPermissions(): bool {
		return $this->getUserType() == USER_TYPE_SUPER_ADMIN;
	}

	protected function doAction(): void {
		$log = (new UpgradeService())->log();
		$text = $log->tail(self::MAX_BYTES);

		// 앞의 BOM 은 메모장과 엑셀이 한글을 바로 읽게 하기 위한 것.
		$response = new CControllerResponseData(['main_block' => "\xEF\xBB\xBF"
			.($text !== '' ? $text : ($log->problem() ?? '로그가 아직 없습니다: '.$log->path())."\n")
		]);
		$response->setFileName('agentupgrade_'.date('Ymd_His').'.log');
		$this->setResponse($response);
	}
}
