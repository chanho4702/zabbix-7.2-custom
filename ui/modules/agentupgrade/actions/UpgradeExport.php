<?php declare(strict_types = 0);
/*
 * 실행 기록 CSV. 지금 화면의 조건(그룹, 호스트, OS)에 맞는 호스트만. mode=latest 현재 상태 / mode=all 전체 기록.
 */

namespace Modules\AgentUpgrade\Actions;

use CController;
use CControllerResponseData;
use CControllerResponseFatal;
use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeExport extends CController {

	private const MAX_ROWS = 50000;
	private const STATUS = ['queued' => '대기', 'working' => '진행 중', 'running' => '진행 중', 'ok' => '성공', 'fail' => '실패',
		'stopped' => '중지 (실행 안 함)', 'set' => '지정'
	];
	private const ROUTES = ['root' => '바로 가능', 'owner' => '바로 가능', 'sudo' => 'sudo 필요', 'manual' => '수동 필요',
		'' => '조사 전'
	];

	protected function init(): void {
		$this->disableCsrfValidation();
	}

	protected function checkInput(): bool {
		$ret = $this->validateInput([
			'mode' => 'required|in latest,all'
		]);

		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions(): bool {
		return $this->getUserType() == USER_TYPE_SUPER_ADMIN;
	}

	protected function doAction(): void {
		$service = new UpgradeService();
		$targets = $service->loadTargets();
		$csv = [['호스트', '이름', 'OS', 'OS 버전', '묶음', '현재 에이전트 버전', '패치 가능 여부', '구분', '패치 파일', '받을 경로', '실행 전 버전',
			'목표 버전', '결과', '실패 유형', '사유', '사용한 스크립트', '실행한 사람', '등록 시각', '마지막 갱신', '출력'
		]];

		$add = static function (array $target, ?array $run) use (&$csv): void {
			$csv[] = [$target['host'], $target['name'], $target['os'], $target['os_version'], $target['group'],
				$target['agent_version'], self::ROUTES[$target['route']],
				$run !== null ? (['survey' => '조사', 'file' => '설정'][$run['kind']] ?? '패치') : '', $run['file'] ?? '', $run['dir'] ?? '',
				$run['version_from'] ?? '', $run['version_to'] ?? '',
				$run !== null ? (self::STATUS[$run['status']] ?? $run['status']) : '미실행', $run['fail_type'] ?? '',
				$run['reason'] ?? '', $run['script_name'] ?? '', $run['username'] ?? '', $run['time'] ?? '',
				$run['updated'] ?? '', $run['output'] ?? ''
			];
		};

		if ($this->getInput('mode') === 'latest') {
			foreach ($targets as $target) {
				$add($target, $target['run'] ?? $target['survey']);
			}
		}
		else {
			foreach ($service->repository()->history(array_keys($targets), self::MAX_ROWS, false) as $row) {
				$add($targets[$row['hostid']], UpgradeService::rowToBrowser($row));
			}
		}

		// 앞의 BOM 은 엑셀이 한글을 바로 읽게 하기 위한 것.
		$response = new CControllerResponseData(['main_block' => "\xEF\xBB\xBF".zbx_toCSV($csv)]);
		$response->setFileName('agent_upgrade_'.date('Ymd_His').'.csv');
		$this->setResponse($response);
	}
}
