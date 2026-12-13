<?php declare(strict_types = 0);
/*
 * 패치 파일 목록을 다시 읽는다. delete 가 있으면 그 파일을 지우고, check 가 있으면 그 파일이 로그인 없이 열리는지 본다.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeFiles extends BaseJson {

	protected const FIELDS = [
		'delete' => 'string',
		'check' => 'string'
	];

	protected function doAction(): void {
		$service = new UpgradeService();

		if ($this->hasInput('check')) {
			$this->respond($service->checkFile($this->getInput('check')));

			return;
		}

		$error = $this->hasInput('delete') ? $service->deleteFile($this->getInput('delete')) : null;

		$this->respond(($error !== null ? ['error' => $error] : []) + ['files' => $service->files()]);
	}
}
