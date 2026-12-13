<?php declare(strict_types = 0);
/*
 * 패치 파일 올리기. 화면이 조각을 순서대로 보내고, 마지막 조각에서 검사한 뒤 패치 폴더에 놓는다.
 */

namespace Modules\AgentUpgrade\Actions;

use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeUpload extends BaseJson {

	protected const FIELDS = [
		'name' => 'required|string',
		'key' => 'required|string',
		'offset' => 'required|int32',
		'total' => 'required|int32',
		'overwrite' => 'in 0,1'
	];

	protected function doAction(): void {
		$chunk = $_FILES['chunk'] ?? null;

		if (!is_array($chunk) || $chunk['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($chunk['tmp_name'])) {
			$this->respond(['error' => '웹 서버가 파일을 받지 못했습니다 (오류 '.(is_array($chunk) ? $chunk['error'] : '없음')
				.'). php.ini 의 file_uploads, upload_tmp_dir 를 확인하세요'
			]);

			return;
		}

		$this->respond((new UpgradeService())->upload($this->getInput('name'), $this->getInput('key'),
			(int) $this->getInput('offset'), (int) $this->getInput('total'), $this->getInput('overwrite', 0) == 1, $chunk['tmp_name']
		));
	}
}
