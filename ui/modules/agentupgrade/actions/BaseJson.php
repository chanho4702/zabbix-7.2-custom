<?php declare(strict_types = 0);
/*
 * 화면 JS 가 부르는 JSON 액션의 공통 부분. Super admin 만, CSRF 토큰 검사 있음.
 */

namespace Modules\AgentUpgrade\Actions;

use CController;
use CControllerResponseData;

abstract class BaseJson extends CController {

	protected const FIELDS = ['hostid' => 'required|id'];

	protected function checkInput(): bool {
		$ret = $this->validateInput(static::FIELDS);

		if (!$ret) {
			$this->respond(['error' => '입력값 오류: '.implode(' ', array_column(get_and_clear_messages(), 'message'))]);
		}

		return $ret;
	}

	protected function checkPermissions(): bool {
		return $this->getUserType() == USER_TYPE_SUPER_ADMIN;
	}

	/**
	 * JSON 으로 받은 패치 설정 목록. 호스트가 많으면 입력 개수 제한(max_input_vars)에 걸려 한 값으로 받는다.
	 *
	 * @return array|null  [['group', 'hostids' => [...], 'file', 'dir', 'script', 'restart']], 모양이 틀리면 null
	 */
	protected function plans(string $field): ?array {
		$plans = json_decode($this->getInput($field), true);
		$result = [];

		foreach (is_array($plans) ? $plans : [] as $plan) {
			if (!is_array($plan) || array_filter($plan, 'is_string') !== $plan) {
				return null;
			}

			$plan += ['group' => '', 'hostids' => '', 'file' => '', 'dir' => '', 'script' => '', 'restart' => 'auto'];
			$hostids = $plan['hostids'] !== '' ? explode(',', $plan['hostids']) : [];

			if (array_filter($hostids, 'ctype_digit') !== $hostids || !in_array($plan['restart'], ['auto', 'script'], true)) {
				return null;
			}

			$result[] = ['hostids' => $hostids] + $plan;
		}

		return $result ?: null;
	}

	protected function respond(array $json): void {
		// 코어가 쌓아 둔 오류(DB, API)가 있으면 함께 돌려준다.
		$messages = array_column(get_and_clear_messages(), 'message');

		if ($messages && array_key_exists('error', $json)) {
			$json['error'] .= ' '.implode(' ', $messages);
		}

		$this->setResponse(new CControllerResponseData([
			'main_block' => json_encode($json, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
		]));
	}
}
