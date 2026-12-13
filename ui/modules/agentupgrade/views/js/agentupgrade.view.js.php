<?php
/**
 * 에이전트 업그레이드 화면과 현황판의 JS. 현황판(board), 순서도, 묶음 표, 대상 목록, 조사/패치 요청, 진행 상황 갱신, 스크립트 보기.
 * 실제 실행은 웹 서버의 작업자가 한다. 이 화면은 대기열에 넣고 상태를 읽어 보여 주기만 한다.
 *
 * @var CView $this
 */
?>
<style>
.au-box { background: #fff; border: 1px solid #dfe4e7; padding: 10px; margin-bottom: 10px; }
[theme="dark-theme"] .au-box { background: #2b2b2b; border-color: #303030; }
.au-box h4 { margin-bottom: 8px; }
.au-box select { max-width: 420px; height: 24px; }
.au-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 8px 0; }
.au-scroll { overflow-x: auto; }
.au-ok { color: #429e47 !important; font-weight: bold; }
.au-fail { color: #e33734 !important; font-weight: bold; }
.au-doing { color: #0275b8 !important; font-weight: bold; }
.au-warn { color: #b36b00 !important; font-weight: bold; }
.au-flow { display: flex; flex-wrap: wrap; gap: 6px; align-items: stretch; list-style: none; margin: 0; padding: 0; }
.au-flow li { display: flex; align-items: center; gap: 6px; }
.au-flow li + li::before { content: '→'; color: #768d99; }
.au-flow .au-step { border: 1px solid #c0c9ce; border-radius: 4px; padding: 6px 10px; min-width: 110px; }
.au-flow .au-now { border: 2px solid #0275b8; padding: 5px 9px; }
.au-flow .au-bad { border: 2px solid #e33734; padding: 5px 9px; }
.au-flow small { display: block; color: #768d99; font-size: 11px; }
.au-dialogue, .au-dialogue * { white-space: normal; }
.au-dialogue pre { white-space: pre-wrap; }
.au-dialogue p, .au-dialogue ul { margin-bottom: 8px; }
.au-detail > div { margin-bottom: 4px; }
.au-detail pre, .au-script { white-space: pre-wrap; word-break: break-all; max-height: 260px; overflow: auto; margin: 4px 0 10px;
	padding: 6px; border: 1px solid #c0c9ce; font-family: monospace; }
.au-script { max-height: 60vh; }
.au-detail summary { cursor: pointer; color: #0275b8; }
.au-run { border-top: 1px solid #c0c9ce; padding: 8px 0; }
.au-box button.au-link { background: none; border: 0; padding: 0; min-height: 0; height: auto; line-height: inherit;
	color: #0275b8; text-align: left; white-space: normal; cursor: pointer; }
.au-reason { max-width: 420px; word-break: break-word; }
.au-plan-box { border: 1px solid #c0c9ce; padding: 8px 12px 10px; margin: 0 0 12px; }
.au-plan-box legend { font-weight: bold; padding: 0 6px; }
.au-plan-grid { display: grid; grid-template-columns: 110px 1fr; gap: 8px 10px; margin: 8px 0; }
.au-plan-grid > label { line-height: 24px; }
.au-plan-grid select, .au-plan-grid input { width: 100%; max-width: 520px; height: 24px; }
.au-plan summary { cursor: pointer; color: #0275b8; }
.au-plan .au-script { max-height: 220px; }
.au-bar:empty { display: none; }
.au-right { margin-left: auto; }
.au-drop { border: 2px dashed #acbbc2; padding: 14px; margin: 8px 0; text-align: center; }
.au-drop-on { border-color: #0275b8; background: #e8f5ff; }
.au-files td { word-break: break-all; }
.au-pages { display: inline-flex; flex-wrap: wrap; gap: 4px; align-items: center; }
.au-filter { display: flex; flex-wrap: wrap; gap: 8px 14px; align-items: end; }
.au-field { display: flex; flex-direction: column; gap: 3px; }
.au-field > span { color: #768d99; font-size: 11px; }
.au-field select, .au-field input { width: 190px; height: 24px; }
.au-field .au-on { outline: 2px solid #0275b8; }
.au-more { margin-top: 8px; }
.au-more summary { cursor: pointer; color: #0275b8; margin-bottom: 6px; }
/* 상태 색. 항상 이름과 수를 같이 쓴다. */
.au-done { --au: #0aac23; } .au-working { --au: #2a78d6; } .au-ready { --au: #9ec5f0; }
.au-blocked { --au: #fbb315; } .au-failed { --au: #dc3c3d; } .au-none { --au: #c2c2c2; }
.au-dot { display: inline-block; width: 10px; height: 10px; border-radius: 2px; background: var(--au); margin-right: 6px; }
.au-split { display: flex; gap: 2px; min-width: 160px; height: 14px; }
.au-split button { all: unset; box-sizing: border-box; cursor: pointer; background: var(--au); border-radius: 3px; min-width: 4px; }
.au-split button:hover { filter: brightness(.88); }
.au-split button:focus-visible { outline: 2px solid #0275b8; outline-offset: 1px; }
.au-split.au-tall { height: 28px; }
.au-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 10px; margin-bottom: 10px; }
.au-tiles .au-box { margin: 0; }
.au-big { font-size: 34px; line-height: 1.2; font-weight: 600; }
.au-meter { height: 8px; border-radius: 4px; background: #cfe2f7; margin: 6px 0; overflow: hidden; }
.au-meter div { height: 100%; border-radius: 4px; background: #2a78d6; transition: width .4s; }
[theme="dark-theme"] .au-meter { background: #24405f; }
.au-legend { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.au-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
</style>
<script>
const agentUpgrade = new class {

	STATUS = {none: '미실행', queued: '대기', doing: '진행 중', ok: '성공', fail: '실패', stopped: '중지 (실행 안 함)'};
	READY = {ready: '바로 가능', sudo: 'sudo 필요', manual: '수동 필요', failed: '조사 실패', doing: '조사 중', none: '조사 전'};
	/** 호스트 한 대는 항상 이 중 하나다. 다 더하면 전체 대수가 된다. */
	PHASE = {done: '전환 완료', working: '패치 중 · 대기', ready: '패치 가능', blocked: '확인 필요', failed: '패치 실패', none: '조사 전 · 조사 중'};
	PATCHED = {done: '패치 완료', todo: '패치 안 됨', working: '패치 중 · 대기'};
	NO_FILTER = {text: '', hostgroup: '', patched: '', version: '', trouble: '', group: '', phase: '', ready: '', stage: ''};
	RESTART = {auto: '화면이 재기동', script: '스크립트가 재기동까지 함'};
	PAGE_SIZES = [10, 20, 50, 100];
	POLL = 2;			// 진행 상황을 읽는 간격 (초)
	STALLED = 600;		// 이 시간(초) 동안 움직임이 없던 대기열은 자동으로 이어 하지 않고 물어본다

	init(data) {
		Object.assign(this, data);

		this.by_id = new Map(this.targets.map(t => [t.hostid, t]));
		this.checked = new Set();
		this.filter = {...this.NO_FILTER};
		// 한 쪽에 몇 대 볼지는 보는 사람 취향이라 브라우저에 기억한다.
		this.page_size = Number(localStorage.getItem('agentupgrade.page_size'));

		if (!this.PAGE_SIZES.includes(this.page_size)) {
			this.page_size = 20;
		}

		this.page = 0;
		this.open = new Set();
		this.last_checked = null;
		this.progress = {queued: 0, working: 0, running: 0, idle: 0};
		this.stalled = false;
		this.ticks = 0;
		this.message = '';

		if (!this.loaded) {
			return;
		}

		// 현황판: 현황 → (필터 + 호스트 목록).  일괄 업그레이드: 순서도 → 필터 → 묶음별 설정 → 호스트 목록
		this.top_box = this.el('div', {class: this.board ? '' : 'au-box'});
		this.groups_box = this.el('div', {class: 'au-box'});
		this.filter_box = this.el('div', {class: 'au-box'});
		this.list_box = this.el('div', {class: 'au-box'});
		this.message_box = this.el('div', {role: 'status', class: 'au-bar'});
		document.getElementById('agentupgrade').append(this.top_box, this.filter_box,
			...(this.board ? [] : [this.groups_box]), this.list_box
		);
		this.buildFilter();
		this.buildList();
		this.render();
		this.poll(true);
	}

	// ── 화면 조각 ─────────────────────────────────────────────────────────

	el(tag, attributes = {}, ...children) {
		const node = document.createElement(tag);

		for (const [key, value] of Object.entries(attributes)) {
			if (key.startsWith('on')) {
				node.addEventListener(key.slice(2), value);
			}
			else if (typeof value === 'boolean') {
				node[key] = value;
			}
			else {
				node.setAttribute(key, value);
			}
		}

		node.append(...children);

		return node;
	}

	button(label, onclick, attributes = {}) {
		return this.el('button', {type: 'button', class: 'btn-alt', onclick, ...attributes}, label);
	}

	link(label, onclick, attributes = {}) {
		return this.button(label, onclick, {class: 'au-link', ...attributes});
	}

	select(options, value, label, onchange) {
		const node = this.el('select', {'aria-label': label, onchange: e => onchange(e.target.value)},
			...options.map(([v, text]) => this.el('option', {value: v}, text))
		);
		node.value = value;

		return node;
	}

	table(header, rows, empty) {
		return this.el('div', {class: 'au-scroll'}, this.el('table', {class: 'list-table'},
			this.el('thead', {}, this.el('tr', {}, ...header.map(h => this.el('th', {}, h)))),
			this.el('tbody', {}, ...(rows.length
				? rows
				: [this.el('tr', {class: 'nothing-to-show'}, this.el('td', {colspan: header.length}, empty))]
			))
		));
	}

	// ── 호스트 상태 ────────────────────────────────────────────────────────

	static simple(run) {
		return !run ? 'none' : (run.status === 'working' || run.status === 'running' ? 'doing' : run.status);
	}

	statusOf(t) {
		return this.constructor.simple(t.run);
	}

	/** 조사 결과 구분. */
	readyOf(t) {
		const survey = this.constructor.simple(t.survey);

		if (survey === 'queued' || survey === 'doing') {
			return 'doing';
		}

		if (survey === 'fail' && t.route !== 'manual' && !(t.run && t.run.id > t.survey.id && t.route !== '')) {
			return 'failed';
		}

		return {root: 'ready', owner: 'ready', sudo: 'sudo', manual: 'manual'}[t.route] ?? 'none';
	}

	/** 현황판의 상태 구분. */
	phaseOf(t) {
		const status = this.statusOf(t);

		if (status === 'queued' || status === 'doing') {
			return 'working';
		}

		if (this.isTarget(t.agent_version)) {
			return 'done';
		}

		return status === 'fail' ? 'failed'
			: {ready: 'ready', sudo: 'blocked', manual: 'blocked', failed: 'blocked'}[this.readyOf(t)] ?? 'none';
	}

	/** 장애: 패치에 실패했거나, 에이전트가 응답하지 않는 등 조사가 안 된 것. 없으면 ''. */
	troubleOf(t) {
		const phase = this.phaseOf(t);

		return phase === 'failed' ? `패치 실패: ${t.run.fail_type}`
			: phase !== 'working' && this.readyOf(t) === 'failed' ? `조사 실패: ${t.survey.fail_type}`
			: '';
	}

	/** 목표 버전이거나 더 새 버전인지. */
	isTarget(version) {
		const [a, b] = [version, this.target].map(v => v.split('.').map(Number));

		return version !== '' && !a.some(isNaN) && (a[0] - b[0] || (a[1] ?? 0) - (b[1] ?? 0) || (a[2] ?? 0) - (b[2] ?? 0)) >= 0;
	}

	/**
	 * 단계별 구분. 0 은 조사, 1~6 은 패치 단계.
	 * @param key  'fail:4' 4단계에서 실패, 'doing:4' 지금 4단계, 'pass:4' 4단계를 지남
	 */
	inStage(t, key) {
		const [kind, n] = key.split(':');
		const step = Number(n);
		const phase = this.phaseOf(t);

		if (step === 0) {
			const ready = this.readyOf(t);

			return kind === 'fail' ? phase === 'blocked'
				: kind === 'doing' ? ready === 'doing'
				: ready !== 'doing' && ready !== 'none' && phase !== 'blocked';
		}

		const status = this.statusOf(t);
		const at = Math.max(1, t.run?.step ?? 0);

		return kind === 'fail' ? phase === 'failed' && at === step
			: kind === 'doing' ? status === 'doing' && at === step
			: status === 'ok' || ((status === 'fail' || status === 'doing') && at > step);
	}

	stageName(step) {
		return Number(step) === 0 ? '조사' : `${step}. ${this.steps[step]}`;
	}

	/** 그 단계에서 막힌 호스트를 다시 실행한다. 조사는 다시 조사하고, 패치는 1단계부터 다시 한다. */
	rerunStage(step) {
		const targets = this.targets.filter(t => this.inStage(t, `fail:${step}`));

		if (Number(step) === 0) {
			this.enqueue('survey', targets);
		}
		else {
			this.openPlan(targets);
		}
	}

	isBusy(t) {
		return [this.statusOf(t), this.constructor.simple(t.survey)].some(s => s === 'queued' || s === 'doing');
	}

	/** 조사와 패치 중 나중에 한 것. */
	lastRun(t) {
		return t.run && (!t.survey || t.run.id > t.survey.id) ? t.run : t.survey;
	}

	/** 그 OS 와 설치 방식에 쓸 수 있는 파일만. OS 를 알 수 없는 파일은 이름 뒤에 표시한다. */
	fileOptions(os, type, empty) {
		return [['', empty], ...this.files
			.filter(f => (f.os === null || f.os === os) && (type === '' || f.package === (type === 'package')))
			.map(f => [f.name, f.os === null ? `${f.name} (OS 확인 필요)` : f.name])
		];
	}

	fileInfo(name) {
		return this.files.find(f => f.name === name);
	}

	fits(os, type, name) {
		return name !== '' && this.fileOptions(os, type, '').some(([file]) => file === name);
	}

	// ── 패치 설정: {file, dir, script, restart} ────────────────────────────

	/** 묶음 설정. 조사 전에 'RHEL 7' 에 저장한 것은 조사 후 나뉜 'RHEL 7 · 압축' 에도 쓴다. */
	groupPlan(group, os, type) {
		const base = group.split(' · ')[0];
		const shared = this.plans[base];

		return this.plans[group] ?? (shared && this.fits(os, type, shared.file)
			? shared
			: {file: [this.defaults[group], this.defaults[base]].find(name => this.fits(os, type, name ?? '')) ?? '', dir: '', script: '', restart: 'auto'}
		);
	}

	planOf(t) {
		return t.plan ?? this.groupPlan(t.group, t.os, t.type);
	}

	/** 설정에서 실제로 쓸 스크립트. @return {name, body, problem} 또는 null */
	scriptOf(plan, os) {
		if (plan.script !== '') {
			return this.installers.find(s => s.ref === plan.script) ?? {name: plan.script, body: '', problem: '스크립트가 없어짐'};
		}

		const name = this.fileInfo(plan.file)?.auto[os] ?? '';

		return name === '' ? null : {name, body: this.scripts[name] ?? '', problem: ''};
	}

	/** 이 설정으로 패치할 수 없는 이유. 없으면 null. */
	planProblem(plan, os, type) {
		const script = this.scriptOf(plan, os);

		return plan.file === '' ? '패치 파일을 고르지 않음'
			: !this.fits(os, type, plan.file) ? '지정한 파일을 이 서버에 쓸 수 없음'
			: plan.dir !== '' && !(os === 'windows' ? /^[A-Za-z]:\\[\w.\\-]*$/ : /^\/[\w./@+-]*$/).test(plan.dir) ? '받을 경로가 올바르지 않음 (빈칸 없는 전체 경로)'
			: !script ? '설치 스크립트를 고르지 않음'
			: script.problem !== '' ? `스크립트 사용 불가: ${script.problem}`
			: null;
	}

	planText(plan, os) {
		return [plan.dir === '' ? '' : `경로 ${plan.dir}`, this.scriptOf(plan, os)?.name ?? '스크립트 없음',
			plan.restart === 'script' ? this.RESTART.script : ''
		].filter(Boolean).join(' · ');
	}

	/** 파일만 바꾼다. 패키지 ↔ 압축으로 바뀌면 골라 둔 스크립트가 맞지 않으므로 자동으로 되돌린다. */
	withFile(plan, file) {
		const same = this.fileInfo(plan.file)?.package === this.fileInfo(file)?.package;

		return {...plan, file, script: same ? plan.script : ''};
	}

	/**
	 * 설정을 서버에 저장하고 화면에도 반영한다. 다른 관리자와 다른 화면에서도 같은 값을 쓴다.
	 * @param changes  [{group, plan}] 또는 [{targets, plan}]. 호스트별인데 plan 이 null 이면 묶음 설정으로 되돌린다
	 */
	async savePlans(changes) {
		const result = await this.request('plan', {plans: JSON.stringify(changes.map(({group = '', targets = [], plan}) => (
			{group, hostids: targets.map(t => t.hostid).join(','), ...(plan ?? {file: ''})}
		)))});

		if (result.saved) {
			for (const {group, targets = [], plan} of changes) {
				if (group) {
					this.plans[group] = plan;
				}

				targets.forEach(t => t.plan = plan);
			}
		}

		this.message = result.error ?? '패치 설정을 저장했습니다.';
		this.render();

		return !result.error;
	}

	count(targets, fn, keys = []) {
		const counts = Object.fromEntries(keys.map(key => [key, 0]));

		for (const t of targets) {
			const key = fn(t);

			if (key !== null) {
				counts[key] = (counts[key] || 0) + 1;
			}
		}

		return counts;
	}

	// ── 순서도 ─────────────────────────────────────────────────────────────

	renderFlow() {
		const n = this.targets.length;
		const ready = this.count(this.targets, t => this.readyOf(t), Object.keys(this.READY));
		const run = this.count(this.targets, t => this.statusOf(t), Object.keys(this.STATUS));
		const surveyed = n - ready.none - ready.doing;
		const started = n - run.none;
		const now = ready.doing || (!surveyed && !started) ? 1
			: run.doing || run.queued ? 3
			: run.ok || run.fail ? 4
			: 2;
		const steps = [
			['조사', `${surveyed} / ${n}대 끝`],
			['설정 고르기', '파일, 경로, 스크립트'],
			['패치', `진행 ${run.doing} · 대기 ${run.queued}`],
			['결과 확인 · 재시도', `성공 ${run.ok} · 실패 ${run.fail}`]
		];

		this.top_box.replaceChildren(this.el('ol', {class: 'au-flow', 'aria-label': '진행 순서'},
			...steps.map(([title, text], i) => this.el('li', i + 1 === now ? {'aria-current': 'step'} : {},
				this.el('div', {class: i + 1 === now ? 'au-step au-now' : 'au-step'}, `${i + 1}. ${title}`, this.el('small', {}, text))
			))
		), this.message_box);
	}

	/** 호스트 한 대의 패치 순서 (1. 사전 확인 → … → 6. 버전 확인). */
	stepFlow(run) {
		const status = this.constructor.simple(run);

		return this.el('ol', {class: 'au-flow'}, ...Object.entries(this.steps).map(([i, title]) => {
			const here = Number(i) === run.step && status !== 'ok' && status !== 'stopped' && status !== 'queued';
			const done = status === 'ok' ? Number(i) <= run.step : Number(i) < run.step;
			const mark = here ? (status === 'fail' ? ' ✕' : ' …') : (done ? ' ✓' : '');

			return this.el('li', {}, this.el('div', {class: 'au-step' + (here ? (status === 'fail' ? ' au-bad' : ' au-now') : '')},
				`${i}. ${title}${mark}`
			));
		}));
	}

	// ── 현황판 ─────────────────────────────────────────────────────────────

	/** 내림으로 계산한다. 한 대라도 남았으면 100% 로 보이지 않게. */
	percent(n, total) {
		return total ? Math.floor(n * 100 / total) : 0;
	}

	show(filter) {
		this.filter = {...this.NO_FILTER, ...filter};
		this.search.value = this.filter.text;
		this.more.open = false;
		this.page = 0;
		this.render();
		this.filter_box.scrollIntoView({behavior: 'smooth'});
	}

	/** 상태별 비율 막대. 누르면 아래 목록이 그것만 보인다. */
	split(targets, filter = {}, tall = false) {
		const counts = this.count(targets, t => this.phaseOf(t), Object.keys(this.PHASE));

		return this.el('div', {class: tall ? 'au-split au-tall' : 'au-split'},
			...Object.entries(counts).filter(([, n]) => n).map(([phase, n]) => {
				const label = `${this.PHASE[phase]} ${n}대 (${this.percent(n, targets.length)}%)`;

				return this.el('button', {type: 'button', class: `au-${phase}`, style: `flex: ${n} 1 0`, title: label, 'aria-label': label,
					onclick: () => this.show({...filter, phase})
				});
			})
		);
	}

	tile(title, n, total, text) {
		const percent = this.percent(n, total);

		return this.el('div', {class: 'au-box'},
			this.el('div', {}, title), this.el('div', {class: 'au-big'}, `${percent}%`),
			this.el('div', {class: 'au-meter', role: 'progressbar', 'aria-label': title, 'aria-valuenow': String(percent),
				'aria-valuemin': '0', 'aria-valuemax': '100'}, this.el('div', {style: `width: ${percent}%`})
			),
			this.el('div', {class: 'grey'}, text)
		);
	}

	/** 조사가 끝날 때까지 남은 시간. 이 창에서 본 속도로 계산한다. */
	remaining(left) {
		if (!left) {
			this.pace = null;

			return '';
		}

		// 새로 넣어서 늘었으면 처음부터 다시 잰다.
		if (!this.pace || left > this.pace.last) {
			this.pace = {left, at: Date.now()};
		}

		this.pace.last = left;
		const done = this.pace.left - left;
		const seconds = (Date.now() - this.pace.at) / 1000;

		return done >= 5 && seconds >= 5 ? ` · 약 ${Math.ceil(left * seconds / done / 60)}분 남음` : '';
	}

	renderBoard() {
		const n = this.targets.length;
		const phases = this.count(this.targets, t => this.phaseOf(t), Object.keys(this.PHASE));
		const surveying = this.targets.filter(t => this.readyOf(t) === 'doing').length;
		const surveyed = n - surveying - this.targets.filter(t => this.readyOf(t) === 'none').length;
		const tried = this.targets.filter(t => ['ok', 'fail'].includes(this.statusOf(t)));
		const good = tried.filter(t => this.phaseOf(t) === 'done').length;

		this.top_box.replaceChildren(
			this.el('div', {class: 'au-box'},
				this.el('div', {class: 'au-bar'},
					this.button(`전체 ${n}대 전수 조사`, () => this.enqueue('survey', this.targets), {class: '', disabled: !n || surveying === n}),
					this.button('대기 중인 것 중지', () => this.stop(), {disabled: !this.progress.queued}),
					this.el('span', {class: 'grey'}, 'OS, 에이전트 버전, 권한, 설치 방식을 확인만 합니다. 서버를 바꾸지 않습니다.')
				),
				this.message_box
			),
			this.el('div', {class: 'au-tiles'},
				this.tile(`${this.target} 전환율`, phases.done, n, `${phases.done} / ${n}대`),
				this.tile('전수 조사', surveyed, n, surveying
					? `${surveyed} / ${n}대 · 남은 ${surveying}대${this.remaining(surveying)}`
					: `${surveyed} / ${n}대${this.remaining(0)}`
				),
				this.tile('패치 성공률', good, tried.length, tried.length
					? `패치를 해 본 ${tried.length}대 중 ${good}대 성공`
					: '아직 패치한 서버 없음'
				)
			),
			this.el('div', {class: 'au-box'},
				this.el('h4', {}, `전체 ${n}대의 지금 상태`),
				this.split(this.targets, {}, true),
				this.el('div', {class: 'au-legend'}, ...Object.entries(this.PHASE).map(([phase, label]) =>
					this.el('button', {type: 'button', class: 'btn-alt', disabled: !phases[phase], onclick: () => this.show({phase})},
						this.el('span', {class: `au-dot au-${phase}`}), `${label} ${phases[phase]} (${this.percent(phases[phase], n)}%)`
					)
				))
			),
			this.el('div', {class: 'au-box'}, this.el('h4', {}, '단계별 현황'), this.stageTable()),
			this.el('div', {class: 'au-box'}, this.el('h4', {}, 'OS · 버전별 현황'), this.osTable()),
			this.el('div', {class: 'au-box'}, this.el('h4', {}, '최근 실행 이력'), this.recentTable())
		);
	}

	stageTable() {
		const number = (kind, step) => {
			const key = `${kind}:${step}`;
			const n = this.targets.filter(t => this.inStage(t, key)).length;

			return [n, this.el('td', {class: 'au-num'}, n ? this.link(String(n), () => this.show({stage: key})) : '0')];
		};
		const rows = [0, ...Object.keys(this.steps)].map(step => {
			const [, pass] = number('pass', step);
			const [, doing] = number('doing', step);
			const [bad, fail] = number('fail', step);
			const why = this.count(this.targets.filter(t => this.inStage(t, `fail:${step}`)), t => Number(step)
				? t.run.fail_type
				: (t.survey?.fail_type || this.READY[this.readyOf(t)])
			);

			return this.el('tr', {}, this.el('td', {class: 'nowrap'}, this.stageName(step)), pass, doing, fail,
				this.el('td', {}, Object.entries(why).map(([type, n]) => `${type} ${n}`).join(', ')),
				this.el('td', {class: 'nowrap'}, bad
					? this.button(Number(step) ? `${bad}대 다시 패치` : `${bad}대 다시 조사`, () => this.rerunStage(step))
					: ''
				)
			);
		});

		return this.table(['단계', '통과', '지금 진행 중', '막힘 · 실패', '이유', '다시 실행'], rows, '');
	}

	osTable() {
		const groups = Map.groupBy ? Map.groupBy(this.targets, t => t.group) : this.targets.reduce(
			(map, t) => map.set(t.group, [...(map.get(t.group) ?? []), t]), new Map()
		);
		const rows = [...groups].sort(([a], [b]) => a.localeCompare(b, 'ko', {numeric: true})).map(([group, targets]) => {
			const done = targets.filter(t => this.phaseOf(t) === 'done').length;
			const versions = this.count(targets, t => t.agent_version || '모름');

			return this.el('tr', {},
				this.el('td', {class: 'nowrap'}, this.link(group, () => this.show({group}))),
				this.el('td', {class: 'au-num'}, String(targets.length)),
				this.el('td', {class: 'au-num'}, `${this.percent(done, targets.length)}%`),
				this.el('td', {style: 'width: 35%'}, this.split(targets, {group})),
				this.el('td', {}, Object.entries(versions).sort(([, a], [, b]) => b - a).map(([v, n]) => `${v} (${n})`).join(', ')),
				this.el('td', {}, targets[0].os === '' ? '' : this.groupFile(group, targets[0].os, targets[0].type))
			);
		});

		return this.table(['OS · 버전', '호스트', '전환율', '상태', '현재 에이전트 버전', '패치 파일 (묶음 전체)'], rows, '호스트가 없습니다.');
	}

	recentTable() {
		const runs = this.targets.flatMap(t => [t.survey, t.run].filter(run => run && ['ok', 'fail'].includes(run.status)).map(run => [t, run]))
			.sort(([, a], [, b]) => b.updated.localeCompare(a.updated) || b.id - a.id).slice(0, 8);

		return this.table(['시각', '호스트', '작업', '결과', '내용', '실행한 사람'], runs.map(([t, run]) => this.el('tr', {},
			this.el('td', {class: 'nowrap'}, run.updated),
			this.el('td', {class: 'nowrap'}, this.link(t.name, () => {
				this.show({text: t.host});

				if (!this.open.has(t.hostid)) {
					this.toggleDetail(t.hostid);
				}
			})),
			this.el('td', {}, run.kind === 'upgrade' ? '패치' : '조사'),
			this.el('td', {class: run.status === 'ok' ? 'au-ok' : 'au-fail'}, run.status === 'ok' ? (run.kind === 'upgrade' ? '성공' : '끝') : '실패'),
			this.el('td', {}, run.kind === 'upgrade' && run.status === 'ok'
				? `${run.version_from || '?'} → ${run.version_now || run.version_to}`
				: [run.fail_type, run.reason].filter(Boolean).join(': ')
			),
			this.el('td', {}, run.username)
		)), '아직 실행한 기록이 없습니다.');
	}

	// ── 2, 3. 조사와 묶음별 파일 ────────────────────────────────────────────

	/** 묶음에서 쓸 패치 파일 선택 상자. */
	groupFile(group, os, type) {
		const plan = this.groupPlan(group, os, type);
		const options = this.fileOptions(os, type, '(선택 안 함)');

		if (plan.file !== '' && !options.some(([name]) => name === plan.file)) {
			options.push([plan.file, `${plan.file} (이 묶음에 쓸 수 없음)`]);
		}

		return this.select(options, plan.file, `${group} 패치 파일`,
			file => this.savePlans([{group, plan: this.withFile(plan, file)}])
		);
	}

	renderGroups() {
		const all = this.visible();
		const groups = new Map();

		for (const t of all) {
			if (!groups.has(t.group)) {
				groups.set(t.group, []);
			}
			groups.get(t.group).push(t);
		}

		const rows = [...groups].sort(([a], [b]) => a.localeCompare(b, 'ko', {numeric: true})).map(([group, targets]) => {
			const versions = this.count(targets, t => t.agent_version || '모름');
			const phases = this.count(targets, t => this.phaseOf(t), Object.keys(this.PHASE));
			const {os, type} = targets[0];
			const plan = this.groupPlan(group, os, type);

			return this.el('tr', {},
				this.el('td', {class: 'nowrap'}, group),
				this.el('td', {}, String(targets.length)),
				this.el('td', {}, Object.entries(versions).map(([v, n]) => `${v} (${n})`).join(', ')),
				this.el('td', {}, ...Object.entries(phases).filter(([, n]) => n).map(([phase, n]) =>
					this.el('div', {class: 'nowrap'}, this.el('span', {class: `au-dot au-${phase}`}), `${this.PHASE[phase]} ${n}`)
				)),
				this.el('td', {}, ...(os === '' ? ['조사하면 OS 를 알 수 있습니다'] : [this.groupFile(group, os, type),
					...(plan.file === '' ? [] : [this.el('div', {class: 'grey'}, this.planText(plan, os))])
				])),
				this.el('td', {}, os === '' ? '' : this.button(`${targets.length}대 패치`, () => this.openPlan(targets)))
			);
		});

		this.groups_box.replaceChildren(
			this.el('h4', {}, 'OS · 버전별로 한꺼번에'),
			this.el('div', {class: 'au-bar'},
				this.button(`${all.length}대 조사`, () => this.enqueue('survey', all), {class: '', disabled: !all.length}),
				this.el('span', {class: 'grey'}, '확인만 하고 서버를 바꾸지 않습니다. 위 필터로 고른 호스트만 대상입니다.'),
				this.button(`패치 파일 올리기 · 관리 (${this.files.length})`, () => this.openFiles(), {class: 'btn-alt au-right'})
			),
			this.table(['OS · 버전', '호스트', '현재 에이전트 버전', '상태', '패치 설정 (묶음 전체)', ''], rows, '조건에 맞는 호스트가 없습니다.')
		);
	}

	dialogue(title, content, buttons, size = 'modal-popup-medium') {
		content.classList.add('au-dialogue');

		return overlayDialogue({title, class: `modal-popup ${size}`, content, buttons});
	}

	// ── 4, 5. 대상 목록 ────────────────────────────────────────────────────

	buildFilter() {
		const field = (label, node) => this.el('label', {class: 'au-field'}, this.el('span', {}, label), node);
		const select = (key, label) => {
			const node = this.select([], '', label, value => {
				this.filter[key] = value;
				this.page = 0;
				this.render();
			});
			this.selects[key] = node;

			return field(label, node);
		};

		this.selects = {};
		this.count_text = this.el('strong', {role: 'status'});
		this.search = this.el('input', {type: 'text', placeholder: '이름, IP (쉼표로 여러 개)', oninput: e => {
			this.filter.text = e.target.value;
			this.page = 0;
			this.render();
		}});
		this.more = this.el('details', {class: 'au-more'}, this.el('summary', {}, '상세 필터'), this.el('div', {class: 'au-filter'},
			select('group', 'OS · 버전'), select('phase', '상태'), select('ready', '조사 결과'), select('stage', '단계')
		));
		this.filter_box.append(
			this.el('div', {class: 'au-filter'},
				field('호스트 검색', this.search), select('hostgroup', '호스트 그룹'), select('patched', '패치 여부'),
				select('version', '현재 에이전트 버전'), select('trouble', '장애'),
				this.button('필터 해제', () => this.show({})), this.count_text
			),
			this.more
		);
	}

	/** 선택 상자를 채운다. 조사가 진행되면 값과 대수가 바뀌어서 그릴 때마다 채운다. */
	renderFilter() {
		const options = (counts, labels = null) => Object.keys(labels ?? counts)
			.sort(labels ? () => 0 : (a, b) => a.localeCompare(b, 'ko', {numeric: true}))
			.map(value => [value, `${labels?.[value] ?? value} (${counts[value] ?? 0})`]);
		const by = (fn, labels) => options(this.count(this.targets, fn), labels);
		const groups = {};

		// 상위 그룹(A)을 고르면 하위 그룹(A/B)의 호스트도 나온다.
		for (const t of this.targets) {
			const names = new Set(t.hostgroups.flatMap(name => name.split('/').map((part, i, parts) => parts.slice(0, i + 1).join('/'))));
			names.forEach(name => groups[name] = (groups[name] ?? 0) + 1);
		}

		const troubles = this.count(this.targets, t => this.troubleOf(t) || null);
		const total = Object.values(troubles).reduce((a, b) => a + b, 0);
		const values = {
			hostgroup: options(groups),
			patched: by(t => this.patchedOf(t), this.PATCHED),
			version: by(t => t.agent_version || '모름'),
			trouble: [['*', `장애난 것 모두 (${total})`], ...options(troubles)],
			group: by(t => t.group),
			phase: by(t => this.phaseOf(t), this.PHASE),
			ready: by(t => this.readyOf(t), this.READY),
			stage: [0, ...Object.keys(this.steps)].flatMap(step => Object.entries({fail: '막힘 · 실패', doing: '진행 중', pass: '통과'})
				.map(([kind, label]) => [`${kind}:${step}`, `${this.stageName(step)} - ${label}`])
			)
		};

		for (const [key, list] of Object.entries(values)) {
			const node = this.selects[key];

			// 고른 값이 0 대가 되어 목록에서 빠져도 필터를 몰래 풀지 않는다.
			if (this.filter[key] !== '' && !list.some(([value]) => value === this.filter[key])) {
				list.push([this.filter[key], `${this.filter[key]} (0)`]);
			}

			// 펼쳐 놓은 필터는 목록을 바꾸지 않는다 (바꾸면 닫힌다).
			if (node !== document.activeElement) {
				node.replaceChildren(this.el('option', {value: ''}, '전체'), ...list.map(([value, label]) => this.el('option', {value}, label)));
			}

			node.value = this.filter[key];
			node.classList.toggle('au-on', this.filter[key] !== '');
		}

		if (['group', 'phase', 'ready', 'stage'].some(key => this.filter[key] !== '')) {
			this.more.open = true;
		}

		this.count_text.textContent = `${this.targets.length}대 중 ${this.visible().length}대`;
	}

	patchedOf(t) {
		const phase = this.phaseOf(t);

		return phase === 'done' || phase === 'working' ? phase : 'todo';
	}

	visible() {
		const f = this.filter;
		const words = f.text.split(',').map(word => word.trim().toLowerCase()).filter(Boolean);

		return this.targets.filter(t => (!words.length || words.some(word => `${t.host} ${t.name} ${t.address} ${t.os_version}`.toLowerCase().includes(word)))
			&& (f.hostgroup === '' || t.hostgroups.some(name => name === f.hostgroup || name.startsWith(`${f.hostgroup}/`)))
			&& (f.patched === '' || this.patchedOf(t) === f.patched)
			&& (f.version === '' || (t.agent_version || '모름') === f.version)
			&& (f.trouble === '' || (f.trouble === '*' ? this.troubleOf(t) !== '' : this.troubleOf(t) === f.trouble))
			&& (f.group === '' || t.group === f.group)
			&& (f.phase === '' || this.phaseOf(t) === f.phase)
			&& (f.ready === '' || this.readyOf(t) === f.ready)
			&& (f.stage === '' || this.inStage(t, f.stage))
		);
	}

	buildList() {
		const csv = mode => window.open(`zabbix.php?action=agentupgrade.export&mode=${mode}`);

		this.run_bar = this.el('div', {class: 'au-bar'});
		this.table_box = this.el('div');
		this.page_bar = this.el('span', {class: 'au-pages'});
		const size = this.select(this.PAGE_SIZES.map(n => [n, `${n}대씩 보기`]), this.page_size, '한 쪽에 볼 호스트 수', value => {
			// 지금 보던 첫 호스트가 계속 보이게 한다.
			const first = this.page * this.page_size;
			this.page_size = Number(value);
			localStorage.setItem('agentupgrade.page_size', value);
			this.goto(Math.floor(first / this.page_size));
		});

		this.list_box.append(
			this.el('h4', {}, this.board ? '호스트별 현황과 이력' : '호스트별로'),
			this.run_bar, this.el('div', {class: 'au-bar'}, size, this.page_bar), this.table_box,
			this.el('div', {class: 'au-bar'},
				this.button('현재 상태 CSV', () => csv('latest')),
				this.button('전체 실행 기록 CSV', () => csv('all')),
				...(this.log_file === '' ? [] : [
					this.button('로그 파일 내려받기', () => window.open('zabbix.php?action=agentupgrade.log')),
					this.el('span', {class: 'grey'}, `웹 서버: ${this.log_file}`)
				])
			)
		);
	}

	render() {
		if (this.board) {
			this.renderBoard();
		}
		else {
			this.renderFlow();
			this.renderGroups();
		}

		this.renderFilter();
		this.renderList();
	}

	renderList() {
		const visible = this.visible();
		const pages = Math.max(1, Math.ceil(visible.length / this.page_size));
		this.page = Math.min(this.page, pages - 1);
		const shown = visible.slice(this.page * this.page_size, (this.page + 1) * this.page_size);
		const selected = () => this.targets.filter(t => this.checked.has(t.hostid));
		const hidden = this.checked.size - visible.filter(t => this.checked.has(t.hostid)).length;
		const none = {disabled: !this.checked.size};

		this.run_bar.replaceChildren(
			this.button(`${visible.length}대 모두 체크`, () => this.check(visible), {disabled: !visible.length}),
			this.button('체크 해제', () => {
				this.checked.clear();
				this.renderList();
			}, none),
			this.el('strong', {}, `체크 ${this.checked.size}대`),
			...(hidden ? [this.el('span', {class: 'au-warn'}, `(필터에 가려진 ${hidden}대 포함)`)] : []),
			this.button('조사', () => this.enqueue('survey', selected()), none),
			this.button('패치 / 재시도', () => this.openPlan(selected()), {class: '', ...none}),
			...(!this.board && this.progress.queued ? [this.button('대기 중인 것 중지', () => this.stop())] : [])
		);

		this.renderMessage();
		this.table_box.replaceChildren(this.table(
			['', '호스트', '호스트 그룹', 'OS', '현재 버전', '상태', '패치 설정', '이유 (누르면 이력)', '마지막 실행', ''],
			shown.flatMap(t => this.hostRows(t)), '조건에 맞는 호스트가 없습니다.'
		));
		// 쪽 번호는 지금 쪽 주변 5개만 보여 준다.
		const from = Math.max(0, Math.min(this.page - 2, pages - 5));
		const numbers = Array.from({length: Math.min(5, pages)}, (_, i) => from + i);
		const move = (label, page, title) => this.button(label, () => this.goto(page),
			{disabled: page < 0 || page >= pages || page === this.page, title, 'aria-label': title}
		);

		this.page_bar.replaceChildren(
			...(pages > 1 ? [
				move('«', 0, '처음'), move('‹', this.page - 1, '이전'),
				...numbers.map(n => this.button(String(n + 1), () => this.goto(n),
					n === this.page ? {class: '', 'aria-current': 'page'} : {}
				)),
				move('›', this.page + 1, '다음'), move('»', pages - 1, '마지막')
			] : []),
			this.el('span', {class: 'grey'}, visible.length
				? `${visible.length}대 중 ${this.page * this.page_size + 1}–${this.page * this.page_size + shown.length}번째`
				: ''
			)
		);
	}

	goto(page) {
		this.page = page;
		this.renderList();
	}

	renderMessage() {
		const p = this.progress;
		const parts = [this.message];

		if (this.stalled) {
			parts.push(`중단된 작업이 있습니다 (대기 ${p.queued}대).`,
				this.button('이어서 실행', () => {
					this.stalled = false;
					this.kick();
					this.poll();
				}),
				this.button('대기 취소', () => {
					this.stalled = false;
					this.stop();
				})
			);
		}
		else if (p.queued + p.working + p.running) {
			parts.push(`대기 ${p.queued} · 처리 중 ${p.working} · 대상 서버에서 패치 중 ${p.running}. 창을 닫아도 계속 진행됩니다. 로그아웃하면 멈춥니다.`);
		}

		this.message_box.replaceChildren(...parts.filter(part => part !== '')
			.map(part => typeof part === 'string' ? this.el('span', {}, part) : part)
		);
	}

	hostRows(t) {
		const status = this.statusOf(t);
		const phase = this.phaseOf(t);
		const trouble = this.troubleOf(t);
		// 상태 아래에 어느 단계인지, 왜 막혔는지 한 줄 덧붙인다.
		const sub = (phase === 'failed' || phase === 'working') && t.run.step ? `${t.run.step}/6 ${this.steps[t.run.step]}`
			: phase === 'blocked' || trouble !== '' || this.readyOf(t) === 'doing' ? this.READY[this.readyOf(t)]
			: status === 'stopped' ? this.STATUS.stopped
			: '';
		// 패치에 실패한 뒤 조사만 다시 했으면 실패한 이유를 계속 보여 준다.
		const last = status === 'fail' ? t.run : this.lastRun(t);
		const id = `au_${t.hostid}`;
		const file_cell = this.el('td');

		if (t.os !== '') {
			const own = t.plan?.file ?? '';
			const plan = this.planOf(t);
			const options = this.fileOptions(t.os, t.type, `묶음 설정: ${this.groupPlan(t.group, t.os, t.type).file || '(선택 안 함)'}`);

			// 지정한 뒤 파일이 없어졌거나 설치 방식이 달라진 경우에도 무엇을 지정했는지 보이게.
			if (own !== '' && !options.some(([name]) => name === own)) {
				options.push([own, `${own} (이 서버에 쓸 수 없음)`]);
			}

			file_cell.append(this.select(options, own, `${t.name} 패치 파일`,
				file => this.savePlans([{targets: [t], plan: file === '' ? null : this.withFile(plan, file)}])
			));

			if (plan.file !== '') {
				file_cell.append(this.el('div', {class: 'grey'}, (own !== '' ? '따로 설정 · ' : '') + this.planText(plan, t.os)));
			}
		}

		const row = this.el('tr', {'data-hostid': t.hostid},
			this.el('td', {},
				this.el('input', {type: 'checkbox', id, class: 'checkbox-radio', checked: this.checked.has(t.hostid),
					onclick: e => this.toggle(t.hostid, e.target.checked, e.shiftKey)
				}),
				this.el('label', {for: id, 'aria-label': `${t.name} 선택`}, this.el('span'))
			),
			this.el('td', {class: 'nowrap'}, t.name, 
				this.el('div', {class: 'grey'}, [t.name !== t.host ? t.host : '', t.address].filter(Boolean).join(' · '))
			),
			this.el('td', {}, ...t.hostgroups.map(name => this.el('div', {}, name))),
			this.el('td', {}, t.group, this.el('div', {class: 'grey'}, t.os_version)),
			this.el('td', {}, t.agent_version),
			this.el('td', {class: 'nowrap'}, this.el('span', {class: `au-dot au-${phase}`}), this.PHASE[phase],
				this.el('div', {class: trouble !== '' ? 'au-fail' : 'grey'}, sub)
			),
			file_cell,
			this.el('td', {class: 'au-reason'}, last
				? this.link([last.fail_type, last.reason].filter(Boolean).join(': ') || '기록 보기',
					() => this.toggleDetail(t.hostid), {'aria-expanded': String(this.open.has(t.hostid))}
				)
				: ''
			),
			this.el('td', {class: 'nowrap'}, last ? last.updated : ''),
			this.el('td', {class: 'nowrap'}, this.button('이 호스트만', () => this.openPlan([t]), {disabled: this.isBusy(t)}))
		);

		return this.open.has(t.hostid)
			? [row, this.el('tr', {}, this.el('td', {colspan: 10, class: 'au-detail'}, ...this.detail(t)))]
			: [row];
	}

	detail(t) {
		if (!t.history) {
			return ['불러오는 중...'];
		}

		return t.history.map(run => {
			if (run.kind === 'file') {
				return this.el('div', {class: 'au-run'}, this.el('strong', {}, `${run.time}  패치 설정`),
					`  ${run.file}  ${run.dir}  ${run.reason}  (${run.username})`
				);
			}

			const patch = run.kind === 'upgrade';
			const status = this.STATUS[this.constructor.simple(run)];
			const script = run.script || (patch ? '' : this.scripts[run.script_name] ?? '');

			return this.el('div', {class: 'au-run'},
				this.el('div', {},
					this.el('strong', {}, `${run.time}  ${patch ? '패치' : '조사'}  ${patch ? status : (run.status === 'ok' ? '끝' : status)}`),
					patch ? `  ${run.dir === '' ? '' : `${run.dir}/`}${run.file}  ${run.version_from || '?'} → ${run.version_to || '-'}` : '', `  (${run.username})`
				),
				...(patch ? [this.stepFlow(run)] : []),
				this.el('div', {}, [run.fail_type, run.reason].filter(Boolean).join(': ')),
				...(run.fail_type && this.hints[run.fail_type]
					? [this.el('div', {}, this.el('strong', {}, '조치: '), this.hints[run.fail_type])]
					: []
				),
				...(script ? [this.el('details', {},
					this.el('summary', {}, `${patch ? '이 서버에서 실행한 스크립트' : '조사 스크립트'}: ${run.script_name}`),
					this.el('pre', {class: 'au-script'}, script)
				)] : []),
				this.el('pre', {}, run.output || '(출력 없음)')
			);
		});
	}

	toggleDetail(hostid) {
		if (this.open.delete(hostid)) {
			this.renderList();
		}
		else {
			this.open.add(hostid);
			this.renderList();
			this.loadHistory(hostid);
		}
	}

	async loadHistory(hostid) {
		const result = await this.request('history', {hostid});

		if (result.history) {
			this.by_id.get(hostid).history = result.history;
		}
		else {
			this.message = result.error;
		}

		this.renderList();
	}

	check(targets) {
		targets.forEach(t => this.checked.add(t.hostid));
		this.renderList();
	}

	toggle(hostid, checked, shift) {
		const ids = this.visible().map(t => t.hostid);
		const from = shift ? ids.indexOf(this.last_checked) : -1;
		const to = ids.indexOf(hostid);
		const range = from === -1 ? [hostid] : ids.slice(Math.min(from, to), Math.max(from, to) + 1);

		for (const id of range) {
			if (checked) {
				this.checked.add(id);
			}
			else {
				this.checked.delete(id);
			}
		}

		this.last_checked = hostid;
		this.renderList();
	}

	// ── 실행 요청 ──────────────────────────────────────────────────────────

	async request(action, fields = {}) {
		try {
			// 파일이 들어 있으면(올리기) FormData 로 보낸다.
			const body = fields.chunk ? new FormData() : new URLSearchParams();
			Object.entries({...fields, [<?= json_encode(CSRF_TOKEN_NAME) ?>]: this.tokens[action]}).forEach(([key, value]) => body.append(key, value));

			const response = await fetch(`zabbix.php?action=agentupgrade.${action}`, {method: 'POST', body});
			const json = await response.json();

			// 로그인이 풀리거나 권한이 없으면 코어가 다른 모양의 오류를 준다.
			if (json.error && typeof json.error !== 'string') {
				return {error: [json.error.title, ...(json.error.messages ?? [])].filter(Boolean).join(' ')};
			}

			return json;
		}
		catch (e) {
			return {error: `웹 서버 응답을 받지 못했습니다: ${e.message}`};
		}
	}

	/** 이 호스트를 지금 패치할 수 없는 이유. 없으면 null. */
	skipReason(t, plan) {
		const ready = this.readyOf(t);

		return this.isBusy(t) ? '이미 실행 중이거나 대기 중'
			: ready === 'sudo' || ready === 'manual' ? `${this.READY[ready]} (권한을 바꿨으면 다시 조사)`
			: this.planProblem(plan, t.os, t.type) ?? (t.agent_version === this.fileInfo(plan.file).version ? `이미 ${t.agent_version}` : null);
	}

	/**
	 * 패치 창. 어떤 파일을, 어떤 경로에 받아, 어떤 스크립트로 설치할지 고르고 시작한다.
	 * 묶음마다 한 칸이고, 따로 설정한 호스트는 칸을 나눠서 묶음 설정으로 덮어쓰지 않게 한다.
	 */
	openPlan(targets) {
		const rows = new Map();

		for (const t of targets.filter(t => t.os !== '')) {
			const key = `${t.group}|${t.plan ? JSON.stringify(t.plan) : ''}`;

			if (!rows.has(key)) {
				rows.set(key, {key, group: t.group, os: t.os, type: t.type, own: !!t.plan, targets: [], before: this.planOf(t), plan: {...this.planOf(t)}});
			}

			rows.get(key).targets.push(t);
		}

		const all = [...rows.values()];

		// 묶음 전체를 골랐으면 묶음 설정으로, 일부만 골랐으면 그 호스트의 설정으로 저장한다.
		for (const row of all) {
			row.whole = !row.own && this.targets.filter(t => t.group === row.group && !t.plan).length === row.targets.length;
		}

		const content = this.el('div', {class: 'au-plan'});
		const unknown = targets.filter(t => t.os === '').length;
		const runnable = () => all.flatMap(row => row.targets.filter(t => this.skipReason(t, row.plan) === null));
		const save = async () => {
			const changes = all.filter(row => JSON.stringify(row.plan) !== JSON.stringify(row.before))
				.map(row => row.whole ? {group: row.group, plan: row.plan} : {targets: row.targets, plan: row.plan.file === '' ? null : row.plan});

			return !changes.length || this.savePlans(changes);
		};
		let note = '';
		const draw = () => {
			const focus = document.activeElement?.dataset?.key;
			const run = runnable();
			const unsurveyed = run.filter(t => this.readyOf(t) === 'none' || this.readyOf(t) === 'failed').length;
			const ramp = Object.entries(this.conf.ramp).map(([ok, limit]) => `${ok}대 성공할 때까지 ${limit}대씩`);

			content.replaceChildren(
				this.el('p', {}, this.el('strong', {}, run.length ? `${run.length}대를 패치하고 재기동합니다.` : '지금 패치할 수 있는 호스트가 없습니다. 아래 이유를 확인하세요.')),
				...all.map(row => this.planBox(row, draw)),
				...(unknown ? [this.el('p', {}, `OS 를 몰라 제외: ${unknown}대 (먼저 조사)`)] : []),
				...(run.length > 1 ? [this.el('p', {class: 'grey'}, `묶음마다 ${ramp.join(' → ')} → 나머지 (동시에 최대 ${this.conf.max_pending}대). `
					+ `연속 ${this.conf.stop_after_fail}대 실패하면 그 묶음은 자동으로 멈춥니다.`
				)] : []),
				...(unsurveyed ? [this.el('p', {}, `${unsurveyed}대는 조사하지 않았거나 조사에 실패했습니다. 패치 직전에 확인하고, 안 되는 서버는 실패로 남깁니다.`)] : []),
				this.el('div', {class: 'au-bar'},
					this.button('기본 설치 스크립트를 Zabbix 에 등록', async () => {
						const result = await this.request('register');
						this.installers = result.installers ?? this.installers;
						note = result.error ?? (result.added.length ? `등록함: ${result.added.join(', ')}` : '이미 등록되어 있습니다.');
						draw();
					}),
					this.el('a', {href: 'zabbix.php?action=script.list', target: '_blank'}, 'Zabbix 스크립트 메뉴 열기'),
					this.el('span', {role: 'status'}, note)
				)
			);

			if (focus) {
				content.querySelector(`[data-key="${CSS.escape(focus)}"]`)?.focus();
			}

			const start = overlay?.$dialogue.$footer[0].querySelector('button');

			if (start) {
				start.disabled = !run.length;
			}
		};
		let overlay = null;
		draw();
		overlay = this.dialogue('에이전트 패치', content, [
			{title: '패치 시작', enabled: runnable().length > 0, action: async () => {
				// 설정을 저장한 뒤의 값으로 실행한다. 대상은 창에서 보여 준 그대로다.
				const run = runnable();

				if (await save()) {
					this.enqueue('upgrade', run);
				}
			}},
			{title: '설정만 저장', class: 'btn-alt', action: () => {
				save();
			}},
			{title: '취소', class: 'btn-alt', cancel: true, action: () => {}}
		], 'modal-popup-large');
	}

	// ── 패치 파일 올리기 ────────────────────────────────────────────────────

	size(bytes) {
		return bytes === null ? '' : bytes < 1048576 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`;
	}

	/** 파일 하나를 조각으로 나눠 올린다. 조각이 작아야 웹 서버의 업로드 제한(보통 1~2MB)에 걸리지 않는다. */
	async uploadFile(file, overwrite, onprogress) {
		const CHUNK = 512 * 1024;
		const key = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
		let offset = 0;
		let result;

		do {
			const chunk = file.slice(offset, offset + CHUNK);
			result = await this.request('upload', {name: file.name, key, offset, total: file.size, overwrite: overwrite ? 1 : 0, chunk});

			if (result.error) {
				return result;
			}

			offset += chunk.size;
			onprogress(offset / file.size);
		}
		while (offset < file.size);

		return result.done ? result : {error: '끝까지 받지 못했습니다. 다시 올리세요'};
	}

	/** 패치 파일 창: 올리기, 목록, 로그인 없이 열리는지 확인, 지우기. */
	openFiles() {
		const OS = {linux: 'Linux', aix: 'AIX', windows: 'Windows'};
		const content = this.el('div', {class: 'au-files'});
		const overwrite = this.el('input', {type: 'checkbox', id: 'au_overwrite'});
		const input = this.el('input', {type: 'file', multiple: true, 'aria-label': '올릴 패치 파일', onchange: () => {
			upload([...input.files]);
			input.value = '';
		}});
		const results = this.el('div', {role: 'status'});
		const list = this.el('div');
		const checks = {};
		const refresh = files => {
			this.files = files;
			draw();
			this.render();
		};
		const check = async name => {
			checks[name] = {text: '확인 중…'};
			draw();
			const result = await this.request('files', {check: name});
			checks[name] = result.error ? {ok: false, text: result.error} : result;
			draw();
		};
		const upload = async files => {
			input.disabled = true;

			for (const file of files) {
				const line = this.el('div', {}, `${file.name} (${this.size(file.size)}) 올리는 중 0%`);
				results.prepend(line);
				const result = await this.uploadFile(file, overwrite.checked, done => {
					line.textContent = `${file.name} (${this.size(file.size)}) 올리는 중 ${Math.floor(done * 100)}%`;
				});
				line.className = result.error ? 'au-fail' : 'au-ok';
				line.textContent = result.error ? `${file.name}: ${result.error}` : `${file.name}: 올렸습니다. SHA-256 ${result.sha256}`;

				if (!result.error) {
					refresh(result.files);
					check(file.name);
				}
			}

			input.disabled = false;
			overwrite.checked = false;
		};
		const remove = async name => {
			if (!confirm(`웹 서버에서 지웁니다. 되돌릴 수 없습니다.\n\n${name}`)) {
				return;
			}

			const result = await this.request('files', {delete: name});
			results.prepend(this.el('div', {class: result.error ? 'au-fail' : ''}, `${name}: ${result.error ?? '지웠습니다.'}`));

			if (result.files) {
				refresh(result.files);
			}
		};
		const draw = () => {
			list.replaceChildren(this.table(['파일', 'OS', '방식', '버전', '크기', '올린 시각', '로그인 없이 열리는지', ''], this.files.map(f => {
				const state = checks[f.name];

				return this.el('tr', {},
					this.el('td', {}, f.name),
					this.el('td', {class: f.os === null ? 'au-warn' : ''}, OS[f.os] ?? '모름'),
					this.el('td', {class: 'nowrap'}, f.package ? '패키지' : '압축'),
					this.el('td', {}, f.version),
					this.el('td', {class: 'nowrap'}, this.size(f.size)),
					this.el('td', {class: 'nowrap'}, f.time),
					this.el('td', {class: state?.ok === true ? 'au-ok' : state?.ok === false ? 'au-fail' : ''}, f.size === null ? '설정 파일에만 있음'
						: state ? state.text : this.button('확인', () => check(f.name))
					),
					this.el('td', {}, f.size === null ? '' : this.button('지우기', () => remove(f.name)))
				);
			}), '패치 파일이 없습니다.'));
		};
		const drop = this.el('div', {class: 'au-drop',
			ondragover: e => {
				e.preventDefault();
				drop.classList.add('au-drop-on');
			},
			ondragleave: () => drop.classList.remove('au-drop-on'),
			ondrop: e => {
				e.preventDefault();
				drop.classList.remove('au-drop-on');

				if (!input.disabled) {
					upload([...e.dataTransfer.files]);
				}
			}
		}, '파일을 여기에 끌어 놓거나 고르세요  ', input,
			this.el('div', {}, this.el('label', {for: 'au_overwrite'}, overwrite, ' 같은 이름이 있으면 덮어쓰기'))
		);

		draw();
		content.append(
			...(this.upload_problem !== null
				? [this.el('p', {class: 'au-fail'}, this.upload_problem)]
				: [
					this.el('p', {class: 'grey'}, `웹 서버의 ${this.patch_dir} 에 저장합니다. DB 에는 넣지 않습니다. `
						+ '내려받은 원래 이름 그대로 올리세요. 이름으로 OS 와 버전을 알아봅니다.'
					),
					drop, results
				]
			),
			list
		);
		this.dialogue('패치 파일', content, [{title: '닫기', cancel: true, action: () => {}}], 'modal-popup-large');
	}

	/** 패치 창의 한 칸 (묶음 하나). */
	planBox(row, draw) {
		const {plan, os} = row;
		const id = name => `au_plan_${name}_${row.key}`;
		const set = changes => {
			Object.assign(plan, changes);
			draw();
		};
		const field = (label, name, node, hint = '') => {
			node.id = id(name);
			node.dataset.key = id(name);

			return [this.el('label', {for: id(name)}, label), this.el('div', {}, node, hint === '' ? '' : this.el('div', {class: 'grey'}, hint))];
		};
		const files = this.fileOptions(os, row.type, '(선택 안 함)');

		if (plan.file !== '' && !files.some(([name]) => name === plan.file)) {
			files.push([plan.file, `${plan.file} (이 서버에 쓸 수 없음)`]);
		}

		const auto = this.fileInfo(plan.file)?.auto[os] ?? '';
		const option = s => {
			const node = this.el('option', {value: s.ref}, s.problem === '' ? s.name : `${s.name} (${s.problem})`);
			node.disabled = s.problem !== '';

			return node;
		};
		const registered = this.installers.filter(s => s.source === 'zabbix' && (s.os === '' || (s.os === 'windows') === (os === 'windows')));
		const own = this.installers.filter(s => s.source === 'module' && (s.os === 'windows') === (os === 'windows'));
		const scripts = this.el('select', {onchange: e => set({script: e.target.value})},
			this.el('option', {value: ''}, auto === '' ? '(선택하세요)' : `자동: ${auto}`),
			this.el('optgroup', {label: registered.length ? 'Zabbix 에 등록된 스크립트' : 'Zabbix 에 등록된 스크립트 (없음)'}, ...registered.map(option)),
			this.el('optgroup', {label: '이 모듈의 스크립트'}, ...own.map(option))
		);
		scripts.value = plan.script;

		const script = this.scriptOf(plan, os);
		const skipped = this.count(row.targets, t => this.skipReason(t, plan));
		const names = row.targets.slice(0, 5).map(t => t.name).join(', ') + (row.targets.length > 5 ? ` 외 ${row.targets.length - 5}대` : '');
		const preview = this.el('details', {ontoggle: e => row.preview = e.target.open},
			this.el('summary', {}, '설치 스크립트 내용 보기'),
			this.el('pre', {class: 'au-script'}, script?.body || '(없음)'),
			this.el('div', {class: 'grey'}, '쓸 수 있는 변수: $FILE 받은 파일, $DIR 작업 폴더, $BIN 지금 에이전트 실행 파일, $CONF 설정 파일, $VERSION 목표 버전. 0 이 아닌 값으로 끝나면 실패입니다.')
		);
		preview.open = !!row.preview;

		return this.el('fieldset', {class: 'au-plan-box'},
			this.el('legend', {}, `${row.group} · ${row.targets.length}대${row.own ? ' (따로 설정한 호스트)' : ''}`),
			this.el('div', {class: 'grey'}, names),
			this.el('div', {class: 'au-plan-grid'},
				...field('① 패치 파일', 'file', this.select(files, plan.file, '패치 파일', file => set(this.withFile(plan, file)))),
				...field('② 받을 경로', 'dir', this.el('input', {type: 'text', value: plan.dir, maxlength: 200,
					placeholder: `비우면 작업 폴더 (${this.work_dir[os]})`, onchange: e => set({dir: e.target.value.trim()})
				}), '대상 서버에서 파일을 둘 폴더. 없으면 만들고, 같은 이름의 파일은 새로 받습니다.'),
				...field('③ 설치 스크립트', 'script', scripts),
				...field('④ 재기동', 'restart', this.select(Object.entries(this.RESTART), plan.restart, '재기동', restart => set({restart})),
					plan.restart === 'script' ? '스크립트가 에이전트를 재기동하지 않으면 버전 확인에서 실패합니다.' : ''
				)
			),
			preview,
			...Object.entries(skipped).map(([why, n]) => this.el('div', {class: 'au-warn'}, `제외 ${n}대: ${why}`)),
			this.el('div', {class: 'grey'}, row.whole
				? '여기서 바꾼 값은 이 묶음의 설정으로 저장됩니다.'
				: '여기서 바꾼 값은 이 호스트들에만 저장됩니다.'
			)
		);
	}

	/** @param kind  survey / upgrade */
	async enqueue(kind, targets) {
		const runs = new Map();

		for (const t of targets.filter(t => !this.isBusy(t))) {
			const plan = JSON.stringify(kind === 'upgrade' ? this.planOf(t) : {});
			runs.set(plan, [...(runs.get(plan) ?? []), t.hostid]);
		}

		const result = runs.size
			? await this.request('enqueue', {kind, runs: JSON.stringify([...runs].map(([plan, ids]) => ({...JSON.parse(plan), hostids: ids.join(',')})))})
			: {error: '대상이 모두 이미 실행 중이거나 대기 중입니다.'};

		this.message = result.error ?? `${result.queued}대를 ${kind === 'survey' ? '조사' : '패치'} 대기열에 넣었습니다.`;
		this.stalled = false;
		this.kick();
		this.poll();
	}

	async stop() {
		const result = await this.request('stop');
		this.message = result.error ?? '대기 중이던 것을 중지했습니다. 이미 시작한 패치는 끝까지 확인합니다.';
		this.poll();
	}

	/** 웹 서버의 작업자를 깨운다. 이미 다 돌고 있으면 아무 일도 하지 않는다. */
	kick() {
		for (let i = 0; i < this.conf.workers; i++) {
			this.request('work');
		}
	}

	/** 바뀐 것만 읽어 온다. 남은 일이 있는 동안 반복한다. */
	async poll(first = false) {
		clearTimeout(this.timer);

		const result = await this.request('status', {since: this.now});

		clearTimeout(this.timer);

		if (result.progress) {
			this.now = result.now;
			this.progress = result.progress;
			result.changes.forEach(change => this.apply(change));

			const left = this.progress.queued + this.progress.working + this.progress.running;

			if (first && this.progress.queued && this.progress.idle > this.STALLED) {
				this.stalled = true;
			}

			if (left && !this.stalled) {
				// 작업자가 웹 서버 재시작 등으로 죽었을 수 있어 10초마다 깨운다.
				if (this.ticks++ % 5 === 0) {
					this.kick();
				}

				this.timer = setTimeout(() => this.poll(), this.POLL * 1000);
			}
		}
		else {
			this.message = result.error;
			this.timer = setTimeout(() => this.poll(), this.POLL * 5000);
		}

		// 표에서 파일을 고르는 중이면 선택 상자가 닫히지 않게 다음 번에 그린다. 표 밖의 선택 상자(필터, 보기 개수)는 상관없다.
		const focused = document.activeElement;

		if (focused?.tagName === 'SELECT' && focused.closest('table') && this.timer) {
			this.renderMessage();
		}
		else {
			this.render();
		}
	}

	/** 서버가 준 새 상태를 목록에 반영한다. */
	apply(change) {
		const t = this.by_id.get(change.hostid);

		if (!t) {
			return;
		}

		const before = this.lastRun(t);
		Object.assign(t, change);
		const after = this.lastRun(t);

		if (this.open.has(t.hostid) && (before?.updated !== after?.updated || before?.id !== after?.id)) {
			this.loadHistory(t.hostid);
		}
	}
};
</script>
