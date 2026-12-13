<?php declare(strict_types = 0);
/*
 * 설치 스크립트 고르기. 두 곳에서 가져온다.
 *   zabbix:12              Zabbix 에 등록된 스크립트 (경고 → 스크립트). 유형이 "스크립트" 이고 에이전트에서 실행하는 것만
 *   module:install_rpm.sh  이 모듈의 scripts 폴더에 있는 것
 *
 * 등록된 스크립트도 Zabbix 의 실행 기능이 아니라 내용만 가져와 우리 방식으로 돌린다. 에이전트를 재기동해도 끊기지 않게 하려는 것.
 */

namespace Modules\AgentUpgrade\Includes;

use API;

class Scripts {

	/** [등록] 버튼이 Zabbix 에 넣는 것. */
	private const DEFAULTS = [
		'install_rpm.sh' => '[디무브] 에이전트 업그레이드 - rpm 설치',
		'install_targz.sh' => '[디무브] 에이전트 업그레이드 - tar.gz 설치',
		'install_bff.sh' => '[디무브] 에이전트 업그레이드 - AIX bff 설치',
		'install_msi.ps1' => '[디무브] 에이전트 업그레이드 - 윈도우 msi 설치',
		'install_zip.ps1' => '[디무브] 에이전트 업그레이드 - 윈도우 zip 설치'
	];

	/**
	 * 고를 수 있는 스크립트.
	 *
	 * @return array  [['ref', 'name', 'source' => 'zabbix'|'module', 'os' => 'unix'|'windows'|'', 'body', 'problem' => '']]
	 */
	public static function all(): array {
		$list = [];
		$scripts = API::Script()->get([
			'output' => ['scriptid', 'name', 'command'],
			'filter' => ['type' => ZBX_SCRIPT_TYPE_CUSTOM_SCRIPT, 'execute_on' => ZBX_SCRIPT_EXECUTE_ON_AGENT],
			'sortfield' => 'name'
		]) ?: [];

		foreach ($scripts as $script) {
			$list[] = ['ref' => 'zabbix:'.$script['scriptid'], 'name' => $script['name'], 'source' => 'zabbix',
				'os' => self::osOf((string) array_search($script['name'], self::DEFAULTS, true)),
				'body' => $script['command'], 'problem' => Rules::scriptProblem($script['command'])
			];
		}

		foreach (glob(dirname(__DIR__).'/scripts/install_*') ?: [] as $path) {
			$name = basename($path);
			$list[] = ['ref' => 'module:'.$name, 'name' => $name, 'source' => 'module',
				'os' => self::osOf($name), 'body' => Rules::script($name), 'problem' => ''
			];
		}

		return $list;
	}

	/** 파일 이름으로 본 OS. 모르면 '' (사람이 등록한 스크립트). */
	private static function osOf(string $name): string {
		return $name === '' ? '' : (str_ends_with($name, '.ps1') ? 'windows' : 'unix');
	}

	/**
	 * 실행할 스크립트. 고르지 않았으면 설정 파일의 install 에서 OS 와 확장자로 정한다.
	 *
	 * @return array|null  ['name', 'body'].  정해진 것이 없으면 null
	 *
	 * @throws \InvalidArgumentException  고른 스크립트를 쓸 수 없을 때
	 */
	public static function resolve(string $ref, string $os, string $file, array $conf): ?array {
		if ($ref === '') {
			$name = Rules::installScript($os, $file, $conf);

			return $name !== '' ? ['name' => $name, 'body' => Rules::script($name)] : null;
		}

		$script = array_column(self::all(), null, 'ref')[$ref] ?? null;

		if ($script === null) {
			throw new \InvalidArgumentException('고른 스크립트가 없어졌거나 에이전트에서 실행하는 스크립트가 아님 ('.$ref.')');
		}

		if ($script['problem'] !== '') {
			throw new \InvalidArgumentException($script['name'].': '.$script['problem']);
		}

		if ($script['os'] !== '' && ($script['os'] === 'windows') !== ($os === 'windows')) {
			throw new \InvalidArgumentException($script['name'].' 은 이 OS 의 스크립트가 아님');
		}

		return ['name' => ($script['source'] === 'zabbix' ? 'Zabbix 스크립트: ' : '').$script['name'], 'body' => $script['body']];
	}

	/**
	 * 모듈의 기본 설치 스크립트를 Zabbix 에 등록한다. 같은 이름이 있으면 건드리지 않는다.
	 * 범위를 "액션 작업" 으로 해서 호스트 메뉴에 나오지 않게 한다 (패치 파일 없이 실수로 실행하는 것을 막는다).
	 *
	 * @return array  ['added' => [이름], 'kept' => [이름]] 또는 ['error' => ...]
	 */
	public static function register(): array {
		$names = array_column(API::Script()->get(['output' => ['name'], 'filter' => ['name' => array_values(self::DEFAULTS)]]) ?: [],
			'name'
		);
		$new = [];

		foreach (array_diff(self::DEFAULTS, $names) as $file => $name) {
			$new[] = [
				'name' => $name,
				'type' => ZBX_SCRIPT_TYPE_CUSTOM_SCRIPT,
				'scope' => ZBX_SCRIPT_SCOPE_ACTION,
				'execute_on' => ZBX_SCRIPT_EXECUTE_ON_AGENT,
				'command' => Rules::script($file),
				'description' => "에이전트 업그레이드 화면에서 설치 단계에 쓰는 스크립트. 내려받기는 화면이 합니다.\n"
					.'쓸 수 있는 변수: $FILE 받은 파일, $DIR 작업 폴더, $BIN 지금 에이전트 실행 파일, $CONF 설정 파일, $VERSION 목표 버전. '
					.'0 이 아닌 값으로 끝나면 실패입니다.'
			];
		}

		if ($new && !API::Script()->create($new)) {
			return ['error' => 'Zabbix 에 스크립트를 등록하지 못했습니다.'];
		}

		return ['added' => array_column($new, 'name'), 'kept' => $names];
	}
}
