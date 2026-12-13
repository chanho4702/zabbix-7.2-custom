<?php declare(strict_types = 0);
/*
 * 에이전트 업그레이드 화면. 사용 중인 호스트 전체를 주고, 거르는 것은 화면의 필터가 한다.
 */

namespace Modules\AgentUpgrade\Actions;

use CController;
use CControllerResponseData;
use CCsrfTokenHelper;
use Modules\AgentUpgrade\Includes\Rules;
use Modules\AgentUpgrade\Includes\Scripts;
use Modules\AgentUpgrade\Includes\UpgradeService;

class UpgradeView extends CController {

	protected const BOARD = false;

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
		$service = new UpgradeService();
		$conf = $service->conf();
		$table_ok = $service->repository()->ensureTable();
		$list = Rules::listFiles($conf);
		$now = time() - 2;
		$targets = $table_ok ? $service->loadTargets() : [];

		// 묶음(OS + 버전)별 기본 파일
		$defaults = [];

		foreach ($targets as $target) {
			if ($target['os'] !== '') {
				$defaults[$target['group']] ??= Rules::defaultFile($target['os'],
					Rules::groupOf($target['os'], $target['os_version'], $conf), $target['type'], $conf
				);
			}
		}

		$files = [];

		foreach ($list['files'] as $name => $file) {
			$files[] = ['name' => (string) $name, 'os' => $file['os'],
				'package' => Rules::isPackage((string) $name, $conf),
				'auto' => array_map(static fn($os) => Rules::installScript($os, (string) $name, $conf),
					['linux' => 'linux', 'aix' => 'aix', 'windows' => 'windows']
				),
				'version' => Rules::targetVersion((string) $name, $conf)
			];
		}

		$tokens = [];

		foreach (['enqueue', 'plan', 'register', 'work', 'status', 'stop', 'history'] as $action) {
			$tokens[$action] = CCsrfTokenHelper::get('agentupgrade.'.$action);
		}

		$response = new CControllerResponseData([
			'board' => static::BOARD,
			'table_error' => $table_ok
				? null
				: '전용 표 '.$conf['table'].' 을 만들지 못했습니다. modules/agentupgrade/sql 의 파일을 Zabbix DB 에서 실행하세요.',
			'files_warning' => $list['warning'],
			'log_warning' => $service->log()->problem(),
			'js' => [
				'board' => static::BOARD,
				'loaded' => $table_ok,
				'target' => (string) $conf['target_version'],
				'targets' => array_values($targets),
				'files' => $files,
				'defaults' => (object) $defaults,
				'plans' => (object) ($table_ok ? $service->groupPlans() : []),
				'installers' => Scripts::all(),
				'work_dir' => $conf['work_dir'],
				'tokens' => $tokens,
				'steps' => Rules::STEPS,
				'hints' => Rules::HINTS,
				'log_file' => $service->log()->path(),
				'scripts' => self::scripts(),
				'now' => $now,
				'conf' => ['ramp' => (object) $conf['ramp']] + array_intersect_key($conf, array_flip(['workers', 'max_pending', 'stop_after_fail', 'ramp']))
			]
		]);
		$response->setTitle(static::BOARD ? '에이전트 업그레이드 현황판' : '에이전트 업그레이드');
		$this->setResponse($response);
	}

	/** 화면에서 미리 볼 스크립트 원본. [파일 이름 => 내용] */
	private static function scripts(): array {
		$scripts = [];

		foreach (scandir(dirname(__DIR__).'/scripts') ?: [] as $name) {
			if (preg_match('/\.(sh|ps1)$/', $name)) {
				$scripts[$name] = Rules::script($name);
			}
		}

		return $scripts;
	}
}
