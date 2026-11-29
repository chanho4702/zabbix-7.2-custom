<?php
/*
 * 로고 바꾸기 설정 견본. (Zabbix 7.0 코어 기능: CBrandHelper)
 *
 * 쓰는 법
 *   1) 로고 이미지를 ui/modules/dmove/assets/img/ 에 넣는다. (배경이 투명한 PNG 나 SVG)
 *        로그인 화면       114 x 30
 *        사이드바 왼쪽 위   91 x 24   (사이드바는 바탕이 어두우니 밝은 글자 로고)
 *        사이드바 접었을 때 24 x 24   (아이콘만)
 *      이미지는 줄이지 않고 원래 크기로 나오므로 위 크기로 만든다.
 *   2) 이 파일을 같은 폴더에 brand.conf.php 로 복사하고, 파일 이름을 맞춘다.
 *   3) 쓰지 않을 줄은 지운다. 지운 항목은 Zabbix 기본 로고/문구가 나온다.
 *
 * 경로는 ui 폴더(zabbix.php 가 있는 곳) 기준이다.
 *
 * 주의: brand.conf.php 가 있으면 코어가 "브랜드 변경" 상태로 바뀌어 아래도 같이 바뀐다.
 *   - 사용자 메뉴의 Support, Integrations 와 로그인 화면의 Support 링크가 숨겨진다.
 *   - 화면마다 있는 ? (Zabbix 문서) 도움말 링크가 사라진다.
 *
 * 로그인 OTP 설정(modules/dmove/conf/login.conf.php)의 'logo' 는 이것과 다르다.
 * 그것은 Zabbix 로고 "아래에" 그림을 하나 더 붙이고, OTP 로그인을 켰을 때만 나온다.
 */

return [
	'BRAND_LOGO' => './modules/dmove/assets/img/logo_login.png',
	'BRAND_LOGO_SIDEBAR' => './modules/dmove/assets/img/logo_sidebar.png',
	'BRAND_LOGO_SIDEBAR_COMPACT' => './modules/dmove/assets/img/logo_compact.png',
	// 화면 아래 "Zabbix 7.0.26. © 2001–2026, Zabbix SIA" 문구를 바꾼다.
	// 'BRAND_FOOTER' => '© DMove',
	// 로그인 화면 [Help] 링크 주소.
	// 'BRAND_HELP_URL' => '/zabbix/license.htm'
];
