<?php
/**
 * 에이전트 설정 일괄 변경 화면 JS.
 *
 * 호스트마다 agentconf.exec 를 단계별로 부른다 (동시 N 개). 브라우저를 닫으면 남은 대상은 실행되지 않는다.
 *
 * 재기동 흐름
 *   재기동 스크립트(28/32번)는 몇십 초 뒤에 재시작하도록 "예약"만 하고 바로 끝난다.
 *   그래서 요청이 성공해도 "요청됨" 으로 두고, conf restart.delay 초 뒤에 응답 확인(verify)을 부른다.
 *   응답 확인은 restart.verify_interval 간격으로 restart.verify_retry 번까지 다시 해 보고, 끝내 안 되면 X.
 *   응답 확인 전인 재기동은 restart.max_pending 대까지만 둔다 (에이전트가 한꺼번에 내려가는 것 방지).
 *   재기동 실패(요청 실패 또는 재기동 후 응답 없음)가 restart.stop_after_fail 번 연속이면 남은 재기동을 멈춘다.
 *
 * @var CView $this
 * @var array $data
 */
?>
<style>
	.agentconf-section { margin-bottom: 18px; }
	.agentconf-h { font-size: 14px; font-weight: bold; margin: 14px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #dfe4e7; }
	.agentconf-scroll { max-height: 560px; overflow: auto; border: 1px solid #dfe4e7; }
	.agentconf-scroll thead th { position: sticky; top: 0; z-index: 1; background: inherit; }
	.agentconf-detail { white-space: pre-wrap; word-break: break-all; max-width: 520px; }
	.agentconf-out { font-family: monospace; font-size: 11px; max-width: 320px; }
	.agentconf-help { margin-top: 4px; }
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
	.agentconf-tfilter { margin: 0 0 6px; padding: 6px 8px; border: 1px solid #dfe4e7; line-height: 30px; }
	.agentconf-tfilter select, .agentconf-tfilter input { vertical-align: middle; }
	#agentconf-targets tr.agentconf-running td { background: rgba(255, 200, 0, .15); }
	#agentconf-targets tr.agentconf-waiting td { background: rgba(0, 150, 255, .08); }
</style>

<script type="text/javascript">
jQuery(function($) {
	var runid = <?= json_encode($data['runid']) ?>,
		scripts = <?= json_encode((object) $data['scripts'], JSON_UNESCAPED_UNICODE) ?>,
		RS = <?= json_encode($data['restart'], JSON_UNESCAPED_UNICODE) ?>,
		STORE_KEY = 'agentconf.settings',
		RST_LABEL = {'': '미실행', pending: '요청됨 (응답 확인 전)', unknown: '요청됨 (응답 확인 못 함)', O: 'O', X: 'X'},
		CLS = {green: '<?= ZBX_STYLE_GREEN ?>', red: '<?= ZBX_STYLE_RED ?>', orange: '<?= ZBX_STYLE_ORANGE ?>',
			grey: '<?= ZBX_STYLE_GREY ?>'},
		running = false,
		stopping = false;

	/* ── 설정값 기억 (브라우저 저장소, DB 사용 안 함) ── */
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

	var $rows = $('#agentconf-targets tr[data-key]');

	/* ── 3. 대상 목록 필터 / 선택 ── */
	var failOnly = false;

	function rowVisible(tr) {
		var text = $.trim($('#agentconf-tf-text').val()).toLowerCase(),
			os = $('#agentconf-tf-os').val(),
			cfg = $('#agentconf-tf-cfg').val(),
			rst = $('#agentconf-tf-rst').val(),
			avail = $('#agentconf-tf-avail').val(),
			r_cfg = tr.getAttribute('data-cfg'),
			r_rst = tr.getAttribute('data-rst');

		if (text !== '' && tr.getAttribute('data-search').indexOf(text) === -1) { return false; }
		if (os !== '' && tr.getAttribute('data-os') !== os) { return false; }
		if (cfg !== '' && (cfg === 'none' ? r_cfg !== '' : r_cfg !== cfg)) { return false; }
		if (rst !== '') {
			if (rst === 'none' && r_rst !== '') { return false; }
			if (rst === 'pending' && r_rst !== 'pending' && r_rst !== 'unknown') { return false; }
			if ((rst === 'O' || rst === 'X') && r_rst !== rst) { return false; }
		}
		if (avail !== '' && tr.getAttribute('data-avail') !== avail) { return false; }
		if (failOnly && tr.getAttribute('data-overall') !== 'X') { return false; }

		return true;
	}

	function applyFilter() {
		$rows.each(function() {
			this.style.display = rowVisible(this) ? '' : 'none';
		});
		updateCounts();
	}

	function visibleRows() {
		return $rows.filter(function() { return this.style.display !== 'none'; });
	}

	function checkedVisibleRows() {
		return visibleRows().filter(function() { return $(this).find('.js-target-check').is(':checked'); });
	}

	function updateCounts() {
		var vis = visibleRows().length,
			chk = $rows.find('.js-target-check:checked').length,
			chk_vis = checkedVisibleRows().length;

		$('#agentconf-tf-count').text('보이는 ' + vis + ' / 전체 ' + $rows.length + '  ·  체크 ' + chk
			+ (chk !== chk_vis ? ' (필터에 가려진 ' + (chk - chk_vis) + '대는 실행 안 함)' : '')
			+ (failOnly ? '  ·  실패(X)만 보는 중' : ''));
		$('#agentconf-target-count').text($('#agentconf-target input:checked').val() === 'visible'
			? '→ ' + vis + '대' : '→ ' + chk_vis + '대');
		$('#agentconf-check-all').prop('checked', vis > 0 && chk_vis === vis);
	}

	$('#agentconf-tf-text').on('input', applyFilter);
	$('#agentconf-tf-os, #agentconf-tf-cfg, #agentconf-tf-rst, #agentconf-tf-avail').on('change', applyFilter);
	$('#agentconf-tf-fail').on('click', function() {
		failOnly = !failOnly;
		$(this).toggleClass('<?= ZBX_STYLE_BTN_ALT ?>', !failOnly);
		applyFilter();
	});
	$('#agentconf-tf-reset').on('click', function() {
		$('#agentconf-tf-text').val('');
		$('#agentconf-tf-os, #agentconf-tf-cfg, #agentconf-tf-rst, #agentconf-tf-avail').val('');
		failOnly = false;
		$('#agentconf-tf-fail').addClass('<?= ZBX_STYLE_BTN_ALT ?>');
		applyFilter();
	});
	$('#agentconf-check-all').on('change', function() {
		visibleRows().find('.js-target-check').prop('checked', this.checked);
		updateCounts();
	});
	$('#agentconf-check-visible').on('click', function() {
		visibleRows().find('.js-target-check').prop('checked', true);
		updateCounts();
	});
	$('#agentconf-uncheck').on('click', function() {
		$rows.find('.js-target-check').prop('checked', false);
		updateCounts();
	});
	$rows.on('change', '.js-target-check', updateCounts);
	$('#agentconf-target').on('change', updateCounts);

	/* ── 실행 작업 설명 ── */
	var MODE_HELP = {
		full: '적용 → 확인 → (설정 O 이고 재기동 스크립트를 골랐으면) 재기동 → 재기동 응답 확인',
		patch: '적용 → 확인. 재기동은 하지 않음 (재기동은 나중에 "재기동만" 으로)',
		apply: '적용 스크립트만 실행. 출력의 Server 줄로 설정 변경 O/X 를 정함',
		check: '확인 스크립트만 실행. 설정 변경 O/X 를 다시 판정 (적용/재기동은 하지 않음)',
		restart: '설정 변경 O 인 호스트만 재기동 → 응답 확인. O 가 아니면 확인 스크립트로 먼저 확인하고, 그래도 아니면 재기동하지 않음',
		verify: '재기동을 요청했던 호스트의 응답만 다시 확인 (재기동을 다시 하지는 않음)'
	};

	function updateModeHelp() {
		$('#agentconf-mode-help').text(MODE_HELP[$('#agentconf-mode input:checked').val()] || '');
	}
	$('#agentconf-mode').on('change', updateModeHelp);
	updateModeHelp();
	applyFilter();

	/* ── 행 표시 ── */
	function scriptsFor(os) {
		return {
			apply: $('[name="script_' + os + '_apply"]').val(),
			check: $('[name="script_' + os + '_check"]').val(),
			restart: $('[name="script_' + os + '_restart"]').val()
		};
	}

	function recount() {
		var c = {};
		$rows.each(function() {
			var os = this.getAttribute('data-os'), r = this.getAttribute('data-overall');
			c[os] = c[os] || {O: 0, X: 0};
			if (r === 'O' || r === 'X') { c[os][r]++; }
		});
		$.each(c, function(os, v) {
			$('#agentconf-cnt-o-' + os).text(v.O);
			$('#agentconf-cnt-x-' + os).text(v.X);
		});
	}

	function paint($td, v, label) {
		$td.text(label).removeClass([CLS.green, CLS.red, CLS.orange, CLS.grey].join(' '))
			.addClass(v === 'O' ? CLS.green : (v === 'X' ? CLS.red : (v === '' ? CLS.grey : CLS.orange)));
	}

	function setRow($tr, res) {
		$tr.attr({'data-cfg': res.cfg, 'data-rst': res.rst, 'data-overall': res.overall,
			'data-rst-clock': res.rst_clock, 'data-rst-req': res.rst_req ? 1 : 0});
		paint($tr.find('.js-cfg'), res.cfg, res.cfg === '' ? '미실행' : res.cfg);
		paint($tr.find('.js-rst'), res.rst, RST_LABEL[res.rst] || res.rst);
		$tr.find('.js-detail').text(res.detail);
		$tr.find('.js-clock').text(res.clock);
	}

	function note($tr, text) {
		var $d = $tr.find('.js-detail'), base = $d.data('base');
		if (base === undefined) {
			base = $d.text();
			$d.data('base', base);
		}
		$d.text((base ? base + '\n' : '') + '▶ ' + text);
	}

	function clearNote($tr) {
		$tr.find('.js-detail').removeData('base');
	}

	/* ── 실행 ── */
	$('#agentconf-start').on('click', function() {
		if (running) {
			return;
		}

		var mode = $('#agentconf-mode input:checked').val() || 'full',
			target = $('#agentconf-target input:checked').val() || 'checked',
			ip = $.trim($('#agentconf-ip').val()),
			conc = Math.max(1, Math.min(10, parseInt($('#agentconf-concurrency').val(), 10) || 1)),
			oses = {},
			picked = [],
			missing = [],
			skipped_verify = 0;

		$('.js-agentconf-run-os:checked').each(function() {
			oses[this.getAttribute('data-os')] = scriptsFor(this.getAttribute('data-os'));
		});

		(target === 'visible' ? visibleRows() : checkedVisibleRows()).each(function() {
			if (!oses[this.getAttribute('data-os')]) { return; }
			// 응답 확인만: 재기동 요청이 받아들여진 호스트만 (요청이 실패했으면 재시작이 없었으므로 확인하면 안 됨)
			if (mode === 'verify' && this.getAttribute('data-rst-req') !== '1') {
				skipped_verify++;
				return;
			}
			picked.push(this);
		});

		if (!/^(\d{1,3}\.){3}\d{1,3}$|^[0-9a-fA-F:]+:[0-9a-fA-F:]*$/.test(ip)) {
			alert('새 서버 IP 를 입력하세요. (예: 10.221.29.103)');
			$('#agentconf-ip').focus();
			return;
		}
		if (!picked.length) {
			alert(target === 'checked'
				? '실행할 호스트를 3번 목록에서 체크하세요. (또는 실행 대상을 "보이는 호스트 전체" 로)'
					+ (skipped_verify ? '\n재기동 요청이 없거나 실패한 호스트 ' + skipped_verify + '대는 응답 확인에서 뺐습니다.' : '')
				: '실행할 대상이 없습니다. (필터, OS "실행" 체크 확인)');
			return;
		}

		// 실행 작업에 필요한 스크립트 (Zabbix 에 있는 호스트가 있는 OS 만)
		var need = {full: 'apply', patch: 'apply', apply: 'apply', check: 'check', restart: 'restart'}[mode],
			need_label = {apply: '적용', check: '확인', restart: '재기동'};
		$.each(oses, function(os, s) {
			if (need && s[need] === '0' && picked.some(function(tr) {
				return tr.getAttribute('data-os') === os && tr.getAttribute('data-hostid') !== '0';
			})) {
				missing.push(os);
			}
		});
		if (missing.length) {
			alert(need_label[need] + ' 스크립트를 고르지 않은 OS: ' + missing.join(', ')
				+ '\n(실행하지 않을 OS 는 2번 표의 "실행" 체크를 끄세요)');
			return;
		}

		var mode_label = $('#agentconf-mode input:checked').parent().find('label').text() || mode,
			summary = $.map(oses, function(s, os) {
				var n = picked.filter(function(tr) { return tr.getAttribute('data-os') === os; }).length;
				if (!n) { return null; }
				var parts = [];
				if (mode === 'full' || mode === 'patch' || mode === 'apply') { parts.push('적용 ' + s.apply); }
				if (mode === 'full' || mode === 'patch' || mode === 'check' || mode === 'restart' || mode === 'verify') {
					parts.push('확인 ' + (s.check === '0' ? (mode === 'verify' || mode === 'restart' ? 'agent.ping' : '적용출력') : s.check));
				}
				if (mode === 'full' || mode === 'restart') {
					parts.push('재기동 ' + (s.restart === '0' ? '안 함' : s.restart));
				}
				return os + ' ' + n + '대: ' + parts.join(', ');
			}).join('\n'),
			restart_note = (mode === 'full' || mode === 'restart')
				? '\n\n재기동: 응답 확인 전 최대 ' + RS.max_pending + '대씩, 연속 ' + RS.stop_after_fail + '건 실패 시 자동 중지'
				: '';

		if (!confirm('[' + mode_label + '] ' + picked.length + '대에 실행합니다.\n\n' + summary
				+ '\n\n판정 기준 IP: ' + ip + '\n동시 실행: ' + conc + restart_note
				+ (skipped_verify ? '\n\n재기동 요청이 없거나 실패한 ' + skipped_verify + '대는 뺐습니다.' : ''))) {
			return;
		}

		saveSettings();
		running = true;
		stopping = false;
		$('#agentconf-start').prop('disabled', true);
		$('#agentconf-stop').prop('disabled', false);
		$('.js-agentconf-script, .js-agentconf-run-os, #agentconf-mode input, #agentconf-target input').prop('disabled', true);

		var skip_unavailable = $('#agentconf-skip-unavailable').is(':checked') ? 1 : 0,
			sid = $('#agentconf-exec input[name="sid"]').val(),
			first_step = (mode === 'full') ? 'patch' : mode,
			queue = [],          // 할 일 {tr, step}
			vq = [],             // 응답 확인 대기 {tr, readyAt, attempt, counted}
			active = 0,
			pending = 0,         // 응답 확인 전인 재기동 수 (이번 실행에서 요청한 것)
			restart_fail = 0,    // 재기동 연속 실패
			restart_stopped = false,
			server_slow = 0,
			SERVER_SLOW_LIMIT = 3,
			total = picked.length,
			finished = 0,
			stat = {cfgO: 0, cfgX: 0, rstO: 0, rstX: 0, rstSkip: 0},
			timer = null;

		$.each(picked, function(i, tr) {
			clearNote($(tr));
			if (first_step === 'verify') {
				vq.push({tr: tr, readyAt: 0, attempt: 1, counted: false});
			}
			else {
				queue.push({tr: tr, step: first_step});
			}
		});

		function delayOf(tr) {
			return (RS.delay[tr.getAttribute('data-os')] || 45) * 1000;
		}

		function progress() {
			var waiting = vq.length;
			$('#agentconf-bar').css('width', (total ? Math.round(finished * 100 / total) : 0) + '%');
			$('#agentconf-progress-text').text('완료 ' + finished + ' / ' + total
				+ '  ·  설정 O ' + stat.cfgO + ' X ' + stat.cfgX
				+ ((mode === 'full' || mode === 'restart' || mode === 'verify')
					? '  ·  재기동 O ' + stat.rstO + ' X ' + stat.rstX + (waiting ? ' 응답 확인 대기 ' + waiting : '')
						+ (stat.rstSkip ? ' 중지로 안 함 ' + stat.rstSkip : '')
					: '')
				+ (running
					? (restart_stopped ? '  ·  재기동 자동 중지됨' : '')
						+ (stopping ? '  ·  중지 중… (실행 중인 건과 재기동 응답 확인만 마침)' : '  ·  실행 중…')
					: '  ·  끝'));
		}

		function finishHost(tr) {
			finished++;
			$(tr).removeClass('agentconf-running agentconf-waiting');
		}

		function stopRestarts(why) {
			if (restart_stopped) {
				return;
			}
			restart_stopped = true;
			alert('재기동 실패가 ' + RS.stop_after_fail + '건 연속 나서 남은 재기동을 멈췄습니다.\n\n마지막 사유: ' + why
				+ '\n\n응답 확인 중인 호스트는 끝까지 확인합니다. 원인을 고친 뒤 3번 목록에서 "재기동" 필터로 골라 "재기동만" 으로 다시 실행하세요.');
		}

		function finish() {
			running = false;
			clearInterval(timer);
			$('#agentconf-start').prop('disabled', false);
			$('#agentconf-stop').prop('disabled', true);
			$('.js-agentconf-script, .js-agentconf-run-os, #agentconf-mode input, #agentconf-target input')
				.prop('disabled', false);
			$rows.removeClass('agentconf-running agentconf-waiting');
			progress();
			recount();
			applyFilter();
		}

		// 다음에 할 일 하나 고르기: 시간이 된 응답 확인 > 재기동(제한 안) > 그 밖
		function pick() {
			var now = Date.now(), i, j;

			for (i = 0; i < vq.length; i++) {
				if (vq[i].readyAt <= now) {
					return {kind: 'verify', item: vq.splice(i, 1)[0]};
				}
			}

			if (stopping) {
				return null;
			}

			for (j = 0; j < queue.length; j++) {
				if (queue[j].step === 'restart') {
					if (restart_stopped) {
						var t = queue.splice(j, 1)[0];
						stat.rstSkip++;
						note($(t.tr), '재기동 자동 중지로 실행 안 함');
						finishHost(t.tr);
						j--;
						continue;
					}
					if (pending >= RS.max_pending) {
						continue;     // 응답 확인 전 재기동이 많으면 기다린다
					}
					// 요청을 보내는 순간부터 센다 (응답을 기다리는 동안 다른 재기동이 더 나가지 않게)
					pending++;
				}
				return {kind: 'task', item: queue.splice(j, 1)[0]};
			}

			return null;
		}

		function pump() {
			var job;
			while (active < conc && (job = pick())) {
				run(job);
			}
			if (active === 0 && !vq.length && (stopping || !queue.length)) {
				finish();
				return;
			}
			progress();
		}

		function call(tr, step, final) {
			var s = oses[tr.getAttribute('data-os')];
			return $.ajax({
				url: 'zabbix.php?action=agentconf.exec',
				type: 'POST',
				dataType: 'json',
				timeout: 300000,
				data: {sid: sid, runid: runid, key: tr.getAttribute('data-key'), mode: step, apply: s.apply,
					check: s.check, restart: s.restart, ip: ip, skip_unavailable: skip_unavailable, final: final ? 1 : 0}
			});
		}

		function slowCheck(res) {
			var text = $.map(res.records || [], function(r) { return r.reason; }).join(' ');
			if (/서버 응답 지연/.test(text)) {
				if (++server_slow >= SERVER_SLOW_LIMIT && !stopping) {
					stopping = true;
					$('#agentconf-stop').prop('disabled', true);
					alert('Zabbix 서버 응답 지연이 ' + SERVER_SLOW_LIMIT + '건 연속 발생해 자동 중지했습니다.\n'
						+ '서버 부하(trapper)를 확인하고 동시 실행 수를 줄여 다시 실행하세요.');
				}
			}
			else {
				server_slow = 0;
			}
		}

		function run(job) {
			var tr = job.item.tr, $tr = $(tr), step = job.kind === 'verify' ? 'verify' : job.item.step,
				final = job.kind === 'verify' && job.item.attempt >= RS.verify_retry;

			active++;
			$tr.removeClass('agentconf-waiting').addClass('agentconf-running');
			note($tr, {patch: '적용·확인 중…', apply: '적용 중…', check: '확인 중…', restart: '재기동 요청 중…',
				verify: '재기동 응답 확인 중… (' + job.item.attempt + '/' + RS.verify_retry + ')'}[step]);

			call(tr, step, final)
				.done(function(res) {
					if (!res || res.error) {
						note($tr, '화면 오류: ' + ((res && res.error) || '응답 없음') + ' (저장 안 됨)');
						if ((job.kind === 'verify' && job.item.counted) || step === 'restart') { pending--; }
						finishHost(tr);
						return;
					}

					slowCheck(res);
					clearNote($tr);
					setRow($tr, res);

					if (step === 'patch' || step === 'apply' || step === 'check') {
						res.cfg === 'O' ? stat.cfgO++ : (res.cfg === 'X' ? stat.cfgX++ : 0);
						if (mode === 'full' && res.cfg === 'O' && oses[tr.getAttribute('data-os')].restart !== '0') {
							queue.unshift({tr: tr, step: 'restart'});
							$tr.removeClass('agentconf-running');
							return;
						}
						finishHost(tr);
					}
					else if (step === 'restart') {
						if (res.rst === 'pending' && res.records.some(function(r) { return r.step === 'restart'; })) {
							restart_fail = 0;
							vq.push({tr: tr, readyAt: Date.now() + delayOf(tr), attempt: 1, counted: true});
							$tr.removeClass('agentconf-running').addClass('agentconf-waiting');
							note($tr, Math.round(delayOf(tr) / 1000) + '초 뒤 응답 확인');
							return;
						}
						pending--;    // 응답 확인으로 넘어가지 않음
						if (res.rst === 'X') {
							stat.rstX++;
							if (++restart_fail >= RS.stop_after_fail) {
								stopRestarts(res.records.length ? res.records[res.records.length - 1].reason : '');
							}
						}
						finishHost(tr);
					}
					else {    // verify
						if (res.wait) {
							var m = /(\d+)초 남음/.exec(res.wait),
								wait_ms = m ? (parseInt(m[1], 10) + 1) * 1000 : RS.verify_interval * 1000;
							if (!m) { job.item.attempt++; }
							job.item.readyAt = Date.now() + wait_ms;
							vq.push(job.item);
							$tr.removeClass('agentconf-running').addClass('agentconf-waiting');
							note($tr, res.wait + ' → ' + Math.round(wait_ms / 1000) + '초 뒤 다시 확인');
							return;
						}
						if (job.item.counted) { pending--; }
						if (res.rst === 'O') {
							stat.rstO++;
							restart_fail = 0;
						}
						else if (res.rst === 'X') {
							stat.rstX++;
							if (++restart_fail >= RS.stop_after_fail) {
								stopRestarts(res.records.length ? res.records[0].reason : '');
							}
						}
						finishHost(tr);
					}
				})
				.fail(function(xhr, status) {
					// 응답 확인은 통신 오류여도 다시 해 본다
					if (job.kind === 'verify' && !final) {
						job.item.attempt++;
						job.item.readyAt = Date.now() + RS.verify_interval * 1000;
						vq.push(job.item);
						note($tr, '통신 오류 (' + status + ') → 다시 확인 예정');
						return;
					}
					note($tr, '통신 오류 (' + status + ' ' + xhr.status + ') - 저장되지 않음, 다시 실행하세요');
					if ((job.kind === 'verify' && job.item.counted) || step === 'restart') { pending--; }
					finishHost(tr);
				})
				.always(function() {
					active--;
					if (finished % 20 === 0) { recount(); }
					pump();
				});
		}

		progress();
		timer = setInterval(pump, 1000);
		pump();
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
			return '실행 중입니다. 페이지를 떠나면 남은 대상과 재기동 응답 확인이 실행되지 않습니다.';
		}
	});
});
</script>
