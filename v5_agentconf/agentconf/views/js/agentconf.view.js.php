<?php
/**
 * 에이전트 설정 일괄 변경 화면 JS.
 * 호스트마다 agentconf.exec 를 불러 실행한다 (동시 N 개). 브라우저를 닫으면 남은 대상은 실행되지 않는다.
 *
 * @var CView $this
 * @var array $data
 */
?>
<style>
	.agentconf-section { margin-bottom: 18px; }
	.agentconf-h { font-size: 14px; font-weight: bold; margin: 14px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #dfe4e7; }
	.agentconf-scroll { max-height: 520px; overflow: auto; border: 1px solid #dfe4e7; }
	.agentconf-scroll thead th { position: sticky; top: 0; z-index: 1; background: inherit; }
	.agentconf-detail { white-space: pre-wrap; word-break: break-all; max-width: 520px; }
	.agentconf-preview { margin-top: 6px; padding: 6px 8px; max-width: 900px; white-space: pre-wrap; word-break: break-all;
		border: 1px dashed #acbbc2; font-size: 11px; }
	.agentconf-progress { display: inline-block; vertical-align: middle; width: 360px; height: 14px; border: 1px solid #acbbc2;
		margin-right: 8px; }
	.agentconf-bar { height: 100%; width: 0; background: #59db8f; transition: width .2s; }
	.agentconf-btn-link { display: inline-block; line-height: 22px; padding: 0 10px; text-decoration: none; }
	.agentconf-filter { margin-bottom: 8px; padding: 8px 0; border: 1px solid #dfe4e7; }
	.agentconf-filter-cols { display: flex; flex-wrap: wrap; }
	.agentconf-filter-cols > ul { flex: 1 1 420px; }
	.agentconf-filter-buttons { text-align: center; margin-top: 6px; }
	#agentconf-targets tr.agentconf-running td { background: rgba(255, 200, 0, .15); }
</style>

<script type="text/javascript">
jQuery(function($) {
	var runid = <?= json_encode($data['runid']) ?>,
		scripts = <?= json_encode((object) $data['scripts'], JSON_UNESCAPED_UNICODE) ?>,
		STORE_KEY = 'agentconf.settings',
		running = false,
		stopping = false;

	/* 스크립트 선택값 기억 (브라우저 저장소, DB 사용 안 함) */
	function saveSettings() {
		var s = {ip: $('#agentconf-ip').val(), concurrency: $('#agentconf-concurrency').val(), scripts: {}};
		$('.js-agentconf-script').each(function() {
			s.scripts[this.name] = this.value;
		});
		try { localStorage.setItem(STORE_KEY, JSON.stringify(s)); } catch (e) {}
	}

	function loadSettings() {
		var s;
		try { s = JSON.parse(localStorage.getItem(STORE_KEY) || 'null'); } catch (e) { s = null; }
		if (!s) {
			return;
		}
		$('.js-agentconf-script').each(function() {
			var v = s.scripts && s.scripts[this.name];
			if (v !== undefined && $(this).find('option[value="' + v + '"]').length) {
				this.value = v;
			}
		});
		if (s.ip) { $('#agentconf-ip').val(s.ip); }
		if (s.concurrency) { $('#agentconf-concurrency').val(s.concurrency); }
	}

	function preview(select) {
		var s = scripts[select.value], $p = $('#agentconf-preview');
		if (!s) {
			$p.hide();
			return;
		}
		$p.text('[' + select.value + '] ' + s.name + '\n' + s.command).show();
	}

	loadSettings();
	$('.js-agentconf-script').on('change', function() { preview(this); saveSettings(); })
		.on('focus mouseenter', function() { preview(this); });
	$('#agentconf-ip, #agentconf-concurrency').on('change', saveSettings);

	if (!runid) {
		return;
	}

	function scriptsFor(os) {
		return {
			apply: $('[name="script_' + os + '_apply"]').val(),
			check: $('[name="script_' + os + '_check"]').val(),
			restart: $('[name="script_' + os + '_restart"]').val()
		};
	}

	function recount() {
		var c = {};
		$('#agentconf-targets tr[data-key]').each(function() {
			var os = this.getAttribute('data-os'), r = this.getAttribute('data-result');
			c[os] = c[os] || {O: 0, X: 0};
			if (r === 'O' || r === 'X') { c[os][r]++; }
		});
		$.each(c, function(os, v) {
			$('#agentconf-cnt-o-' + os).text(v.O);
			$('#agentconf-cnt-x-' + os).text(v.X);
		});
	}

	function setRow($tr, res) {
		var ok = res.result === 'O',
			detail = ok ? res.value + (res.reason ? ' / ' + res.reason : '') : res.reason;
		$tr.attr('data-result', res.result).removeClass('agentconf-running');
		$tr.find('.js-result').text(res.result)
			.toggleClass('<?= ZBX_STYLE_GREEN ?>', ok).toggleClass('<?= ZBX_STYLE_RED ?>', !ok);
		$tr.find('.js-detail').text(detail);
	}

	function progress(done, total, o, x) {
		$('#agentconf-bar').css('width', (total ? Math.round(done * 100 / total) : 0) + '%');
		$('#agentconf-progress-text').text(done + ' / ' + total + '  (O ' + o + ', X ' + x + ')'
			+ (running ? (stopping ? '  중지 중… (실행 중인 건만 마치고 멈춤)' : '  실행 중…') : '  끝'));
	}

	$('#agentconf-start').on('click', function() {
		if (running) {
			return;
		}

		var scope = $('#agentconf-scope input:checked').val() || 'todo',
			ip = $.trim($('#agentconf-ip').val()),
			conc = Math.max(1, Math.min(10, parseInt($('#agentconf-concurrency').val(), 10) || 1)),
			oses = {},
			queue = [],
			missing = [];

		$('.js-agentconf-run-os:checked').each(function() {
			oses[this.getAttribute('data-os')] = scriptsFor(this.getAttribute('data-os'));
		});

		$('#agentconf-targets tr[data-key]').each(function() {
			var os = this.getAttribute('data-os');
			if (!oses[os]) { return; }
			if (scope === 'todo' && this.getAttribute('data-result') === 'O') { return; }
			queue.push(this);
		});

		$.each(oses, function(os, s) {
			// Zabbix 에 없는 호스트만 있는 OS 는 스크립트 없이도 "호스트 없음" 으로 기록된다.
			if (s.apply === '0' && queue.some(function(tr) {
				return tr.getAttribute('data-os') === os && tr.getAttribute('data-hostid') !== '0';
			})) {
				missing.push(os);
			}
		});

		if (!/^(\d{1,3}\.){3}\d{1,3}$|^[0-9a-fA-F:]+:[0-9a-fA-F:]*$/.test(ip)) {
			alert('새 서버 IP 를 입력하세요. (예: 10.221.29.103)');
			$('#agentconf-ip').focus();
			return;
		}
		if (missing.length) {
			alert('적용 스크립트를 고르지 않은 OS: ' + missing.join(', ') + '\n(실행하지 않을 OS 는 "실행" 체크를 끄세요)');
			return;
		}
		if (!queue.length) {
			alert('실행할 대상이 없습니다.');
			return;
		}

		var summary = $.map(oses, function(s, os) {
			var n = queue.filter(function(tr) { return tr.getAttribute('data-os') === os; }).length;
			return n ? os + ' ' + n + '대: 적용 ' + s.apply + ', 확인 ' + (s.check === '0' ? '적용출력' : s.check)
				+ ', 재시작 ' + (s.restart === '0' ? '안 함' : s.restart) : null;
		}).join('\n');

		if (!confirm(queue.length + '대에 실행합니다.\n\n' + summary + '\n\n판정 기준 IP: ' + ip + '\n동시 실행: ' + conc)) {
			return;
		}

		saveSettings();
		running = true;
		stopping = false;
		$('#agentconf-start').prop('disabled', true);
		$('#agentconf-stop').prop('disabled', false);
		$('.js-agentconf-script, .js-agentconf-run-os').prop('disabled', true);

		var skip_unavailable = $('#agentconf-skip-unavailable').is(':checked') ? 1 : 0,
			server_slow = 0,
			SERVER_SLOW_LIMIT = 3,
			total = queue.length, done = 0, o = 0, x = 0, idx = 0, active = 0,
			sid = $('#agentconf-exec input[name="sid"]').val();

		progress(0, total, 0, 0);

		function finish() {
			running = false;
			$('#agentconf-start').prop('disabled', false);
			$('#agentconf-stop').prop('disabled', true);
			$('.js-agentconf-script, .js-agentconf-run-os').prop('disabled', false);
			progress(done, total, o, x);
			recount();
		}

		function next() {
			if (stopping || idx >= queue.length) {
				if (active === 0) { finish(); }
				return;
			}

			var tr = queue[idx++], $tr = $(tr), s = oses[tr.getAttribute('data-os')];
			active++;
			$tr.addClass('agentconf-running');
			$tr.find('.js-result').text('…');

			$.ajax({
				url: 'zabbix.php?action=agentconf.exec',
				type: 'POST',
				dataType: 'json',
				timeout: 300000,
				data: {sid: sid, runid: runid, key: tr.getAttribute('data-key'), apply: s.apply, check: s.check,
					restart: s.restart, ip: ip, skip_unavailable: skip_unavailable}
			})
				.done(function(res) {
					if (!res || res.error) {
						res = {result: 'X', reason: '화면 오류: ' + ((res && res.error) || '응답 없음'), value: ''};
					}
					setRow($tr, res);
					res.result === 'O' ? o++ : x++;

					// Zabbix 서버(trapper)가 밀리면 감시 데이터 수집까지 늦어진다. 연속으로 나면 자동 중지.
					if (/서버 응답 지연/.test(res.reason || '')) {
						if (++server_slow >= SERVER_SLOW_LIMIT && !stopping) {
							stopping = true;
							$('#agentconf-stop').prop('disabled', true);
							alert('Zabbix 서버 응답 지연이 ' + SERVER_SLOW_LIMIT + '건 연속 발생해 자동 중지했습니다.\n'
								+ '서버 부하(trapper)를 확인하고 동시 실행 수를 줄여 "미실행 + 실패(X)만"으로 다시 실행하세요.');
						}
					}
					else {
						server_slow = 0;
					}
				})
				.fail(function(xhr, status) {
					setRow($tr, {result: 'X', value: '', reason: '통신 오류 (' + status + ' ' + xhr.status
						+ ') - 저장되지 않음, 다시 실행하세요'});
					x++;
				})
				.always(function() {
					active--;
					done++;
					progress(done, total, o, x);
					if (done % 20 === 0) { recount(); }
					next();
				});
		}

		for (var i = 0; i < conc; i++) {
			next();
		}
	});

	$('#agentconf-stop').on('click', function() {
		stopping = true;
		$(this).prop('disabled', true);
	});

	$('#agentconf-download').on('click', function(e) {
		if (running && !confirm('아직 실행 중입니다. 지금까지 결과로 받을까요?')) {
			e.preventDefault();
		}
	});

	$(window).on('beforeunload', function() {
		if (running) {
			return '실행 중입니다. 페이지를 떠나면 남은 대상은 실행되지 않습니다.';
		}
	});
});
</script>
