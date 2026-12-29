/* Editor of link pages. */
(() => {
	const root = document.getElementById('avl'), cfg = window.avlCfg;
	if (!root || !cfg) return;
	const t = cfg.t;
	let pages = cfg.pages, dirty = false;

	const h = (tag, attrs = {}, ...kids) => {
		const el = document.createElement(tag);
		for (const [k, v] of Object.entries(attrs)) {
			if (v === null || v === undefined || v === false) continue;
			if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
			else if (k in el && k !== 'list' && k !== 'form') el[k] = v;
			else el.setAttribute(k, v === true ? '' : v);
		}
		el.append(...kids.flat().filter(x => x !== null && x !== undefined && x !== false));
		return el;
	};
	const btn = (text, onclick, cls = '', more = {}) => h('button', { type: 'button', className: 'avl-btn ' + cls, onclick, ...more }, text);
	const field = (label, input) => h('label', {}, label, input);
	const check = (label, checked, onchange) => h('label', { className: 'avl-check' }, h('input', { type: 'checkbox', checked, onchange: e => onchange(e.target.checked) }), label);

	const api = async (path, method, body) => {
		const file = body instanceof FormData;
		const res = await fetch(cfg.rest + path, {
			method, credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, ...(body && !file ? { 'Content-Type': 'application/json' } : {}) },
			body: file ? body : body ? JSON.stringify(body) : undefined,
		}).catch(() => null);
		const data = await res?.json().catch(() => null);
		if (!res?.ok || !data) throw Object.assign(new Error((data && data.message) || t.error), { info: (data && data.data) || {} });
		return data;
	};
	const query = o => (cfg.rest.includes('?') ? '&' : '?') + new URLSearchParams(o);

	const qrSvg = url => {
		const qr = window.qrcode(0, 'M');
		qr.addData(url); qr.make();
		const n = qr.getModuleCount(); let d = '';
		for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (qr.isDark(y, x)) d += `M${x + 4} ${y + 4}h1v1h-1z`;
		return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${n + 8} ${n + 8}" width="1000" height="1000" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h${n + 8}v${n + 8}H0z"/><path d="${d}"/></svg>`;
	};
	const saveFile = (name, type, text) => {
		const a = h('a', { href: URL.createObjectURL(new Blob([text], { type })), download: name });
		document.body.append(a); a.click(); a.remove();
		setTimeout(() => URL.revokeObjectURL(a.href), 5000);
	};
	const tools = p => {
		const box = h('div', { className: 'avl-qr', hidden: true });
		const copy = btn(t.copy, async () => {
			try { await navigator.clipboard.writeText(p.url); copy.textContent = t.copied; setTimeout(() => { copy.textContent = t.copy; }, 2000); } catch { prompt(t.copy, p.url); }
		});
		return [
			h('div', { className: 'avl-do' },
				h('a', { className: 'avl-btn', href: p.url, target: '_blank', rel: 'noopener' }, t.open), copy,
				btn(t.qr, e => {
					if (!box.childElementCount) {
						const svg = qrSvg(p.url);
						const pic = h('div', { role: 'img', ariaLabel: t.qr }); pic.innerHTML = svg;
						box.append(pic, btn(t.qrSave, () => saveFile(`qr-${p.name}.svg`, 'image/svg+xml', svg)));
					}
					box.hidden = !box.hidden;
					e.target.setAttribute('aria-expanded', String(!box.hidden));
				})),
			box,
		];
	};

	/* Views on each of 30 days. The same number stands in words beside it. */
	const chart = p => {
		const top = Math.max(...p.days);
		if (!top) return null;
		const box = h('div', { className: 'avl-days', role: 'img', ariaLabel: t.chart.replace('%s', top) });
		box.append(...p.days.map(n => h('i', { style: `height:${Math.max(n ? 6 : 2, n / top * 100)}%`, title: String(n) })));
		return box;
	};

	/* All my pages */
	const list = () => {
		dirty = false;
		root.replaceChildren(
			h('h2', {}, t.yours),
			h('ul', { className: 'avl-mine' }, pages.map(p => h('li', {},
				h('h3', {}, p.title || '@' + p.name, ' ', p.status !== 'live' && h('span', { className: 'avl-tag' }, t[p.status])),
				h('p', {}, cfg.base + p.name),
				h('p', { className: 'avl-dim' }, t.numbers.replace('%1$s', p.views).replace('%2$s', p.opened)), chart(p),
				h('div', { className: 'avl-do' }, btn(t.change, () => edit(p), 'avl-btn--main')),
				p.status === 'live' && tools(p),
			))),
			cfg.may && pages.length < cfg.max ? btn(t.new, () => edit(null), pages.length ? '' : 'avl-btn--main') : '',
		);
	};

	/* One page */
	const edit = (old, done, filled) => {
		dirty = false;
		const p = filled || (old ? structuredClone(old) : {
			id: 0, name: pages.length ? '' : cfg.suggest, title: pages.length ? '' : cfg.title, about: '', kind: 'person', look: 'night', shape: 'round', color: '',
			group_id: 0, on_profile: true, connect: cfg.bp, moving: true, status: 'live', has_pic: false, blocks: [{ type: 'link', label: '', url: '' }],
		});
		let share = false, picture = null, wrong = -1, wrongText = '', wait, order = 0;

		const frame = h('iframe', { title: t.preview, sandbox: 'allow-same-origin' });
		const show = () => { clearTimeout(wait); wait = setTimeout(async () => {
			const mine = ++order;
			try { const r = await api('/preview', 'POST', { ...p, page: p.id }); if (mine === order) frame.srcdoc = r.html; } catch { /* the preview comes with the next change */ }
		}, 450); };
		const touch = () => { dirty = true; show(); };
		const input = (obj, key, attrs = {}) => h(attrs.rows ? 'textarea' : 'input', { value: obj[key] ?? '', oninput: e => { obj[key] = e.target.value; touch(); }, ...attrs });

		/* Address */
		const nameSay = h('p', { className: 'avl-dim', role: 'status', id: 'avl-name-say' });
		let nameWait;
		const checkName = async () => {
			if (!nameIn.value) { nameSay.textContent = ''; return; }
			const asked = nameIn.value;
			const r = await api('/name' + query({ name: asked, page: p.id }), 'GET').catch(() => null);
			if (!r || asked !== nameIn.value) return;
			nameSay.className = r.problem ? 'avl-error' : 'avl-dim';
			nameSay.textContent = r.problem || (p.id && r.name === old.name ? '' : `${cfg.base}${r.name} · ${t.free}${p.id ? ' ' + t.oldName : ''}`);
		};
		const nameIn = h('input', { className: 'avl-name-in', value: p.name, maxLength: 40, autocomplete: 'off', autocapitalize: 'none', spellcheck: false, 'aria-describedby': 'avl-name-say', oninput: e => {
			p.name = e.target.value; touch(); clearTimeout(nameWait); nameWait = setTimeout(checkName, 400);
		} });

		/* Picture */
		const pictureDel = btn(t.pictureDel, async () => {
			if (picture) { picture = null; file.value = ''; pictureDel.hidden = !p.has_pic; return; }
			try { Object.assign(p, { has_pic: (await api(`/${p.id}/picture`, 'DELETE')).has_pic }); pictureDel.hidden = true; show(); } catch (e) { tell(e.message, true); }
		}, 'avl-text', { hidden: !p.has_pic });
		const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', onchange: () => { picture = file.files[0] || null; pictureDel.hidden = !picture && !p.has_pic; dirty = true; } });

		/* Links */
		const rows = h('ul', { className: 'avl-list' });
		const move = (from, to, focus) => {
			if (to < 0 || to >= p.blocks.length || from === to) return;
			p.blocks.splice(to, 0, p.blocks.splice(from, 1)[0]);
			wrong = -1; draw(); touch();
			if (focus) { const b = rows.children[to].querySelector(focus); (b.disabled ? rows.children[to].querySelector('.avl-sq:not([disabled])') : b)?.focus(); }
		};
		const drag = (e, li) => {
			e.preventDefault();
			const grip = e.currentTarget, from = [...rows.children].indexOf(li);
			grip.setPointerCapture(e.pointerId); li.classList.add('is-moving');
			const over = ev => {
				for (const other of rows.children) {
					const b = other.getBoundingClientRect();
					if (other !== li && ev.clientY > b.top && ev.clientY < b.bottom) {
						const down = [...rows.children].indexOf(li) < [...rows.children].indexOf(other);
						if (down ? ev.clientY > b.top + b.height / 2 : ev.clientY < b.top + b.height / 2) rows.insertBefore(li, down ? other.nextSibling : other);
						break;
					}
				}
				if (ev.clientY < 90) scrollBy(0, -14); else if (ev.clientY > innerHeight - 110) scrollBy(0, 14);
			};
			const stop = () => {
				grip.removeEventListener('pointermove', over);
				li.classList.remove('is-moving');
				const to = [...rows.children].indexOf(li);
				if (to !== from) { p.blocks.splice(to, 0, p.blocks.splice(from, 1)[0]); wrong = -1; draw(); touch(); }
			};
			grip.addEventListener('pointermove', over);
			grip.addEventListener('pointerup', stop, { once: true });
			grip.addEventListener('pointercancel', stop, { once: true });
		};
		const row = (b, i) => {
			const li = h('li', { className: i === wrong ? 'is-wrong' : '' });
			const url = () => field(b.type === 'embed' ? t.urlEmbed : t.url, input(b, 'url', { inputMode: 'url', autocapitalize: 'none', maxLength: 2000 }));
			const bodies = {
				link: () => [
					h('div', { className: 'avl-two' }, field(t.label, input(b, 'label', { maxLength: 120 })), url()),
					h('details', { open: !!(b.note || b.from || b.to) }, h('summary', {}, t.more), h('div', { className: 'avl-more' },
						check(t.star, !!b.star, v => { b.star = v ? 1 : 0; touch(); }),
						field(t.note, input(b, 'note', { maxLength: 160 })),
						h('div', { className: 'avl-two' }, field(t.from, input(b, 'from', { type: 'datetime-local' })), field(t.to, input(b, 'to', { type: 'datetime-local' }))))),
				],
				icon: () => [url()],
				head: () => [field(t.head, input(b, 'label', { maxLength: 120 }))],
				text: () => [field(t.text, input(b, 'label', { rows: 3, maxLength: 600 }))],
				embed: () => [h('div', { className: 'avl-two' }, field(t.label, input(b, 'label', { maxLength: 120 })), url())],
			};
			li.append(
				h('span', { className: 'avl-grip', title: t.drag, 'aria-hidden': 'true', onpointerdown: e => drag(e, li) }, '⠿'),
				h('div', { className: 'avl-body' },
					h('div', { className: 'avl-top' }, h('b', {}, t[b.type]),
						btn('↑', () => move(i, i - 1, '.is-up'), 'avl-sq is-up', { ariaLabel: t.up, title: t.up, disabled: i === 0 }),
						btn('↓', () => move(i, i + 1, '.is-down'), 'avl-sq is-down', { ariaLabel: t.down, title: t.down, disabled: i === p.blocks.length - 1 }),
						btn('✕', () => { p.blocks.splice(i, 1); wrong = -1; draw(); touch(); (rows.children[Math.min(i, p.blocks.length - 1)]?.querySelector('input,textarea') || addFirst).focus(); }, 'avl-sq', { ariaLabel: t.remove, title: t.remove })),
					i === wrong ? h('p', { className: 'avl-error', id: 'avl-wrong' }, wrongText) : '', b.bad ? h('p', { className: 'avl-error' }, t.bad) : '',
					...bodies[b.type](),
					b.opened ? h('p', { className: 'avl-dim' }, t.opened.replace('%s', b.opened)) : ''));
			return li;
		};
		const draw = () => rows.replaceChildren(...p.blocks.map(row));
		const add = type => {
			if (p.blocks.length >= cfg.maxBlocks) return;
			p.blocks.push({ type, label: '', url: '' }); draw(); touch();
			rows.lastElementChild.querySelector('input,textarea').focus();
		};
		const many = h('textarea', { rows: 6 });
		const paste = h('div', { className: 'avl-more', hidden: true }, field(t.pasteHelp, many), h('div', {}, btn(t.pasteAdd, () => {
			p.blocks = p.blocks.filter(b => b.url || b.label);
			for (const line of many.value.split('\n')) {
				const m = line.trim().match(/^(.*?)[\s:|–-]*((?:https?:\/\/|www\.)\S+|\S+@\S+\.\S+|[\w-]+(?:\.[\w-]+)+(?:\/\S*)?)$/i);
				if (m && p.blocks.length < cfg.maxBlocks) p.blocks.push({ type: 'link', label: m[1].trim(), url: m[2] });
			}
			many.value = ''; paste.hidden = true; draw(); touch();
		})));

		const addFirst = btn(t.link, () => add('link'));

		/* Filling in from a file made by "Download my links" */
		const backup = h('input', { type: 'file', accept: '.json,application/json', hidden: true, onchange: async () => {
			try {
				const data = JSON.parse(await backup.files[0].text());
				if (!Array.isArray(data.blocks)) throw 0;
				p.blocks = data.blocks.filter(b => t[b?.type]).slice(0, cfg.maxBlocks).map(({ id, opened, bad, ...b }) => b);
				for (const k of ['title', 'about']) if (typeof data[k] === 'string') p[k] = data[k];
				for (const [k, all] of [['kind', cfg.kinds], ['look', cfg.looks]]) if (all[data[k]]) p[k] = data[k];
				if (['round', 'soft', 'square'].includes(data.shape)) p.shape = data.shape;
				if (/^#[0-9a-f]{6}$/.test(data.color)) p.color = data.color;
				edit(p.id ? pages.find(x => x.id === p.id) : null, false, p);
			} catch { tell(t.restoreBad, true); }
			backup.value = '';
		} });

		/* Look */
		const radio = (name, key, val, inner) => h('label', { className: name === 'look' ? 'avl-look' : 'avl-check' }, h('input', { type: 'radio', name: 'avl-' + name, checked: p[key] === val, onchange: () => { p[key] = val; touch(); } }), ...inner);
		const color = h('input', { type: 'color', value: p.color || '#f0c06a', ariaLabel: t.color, disabled: !p.color, oninput: e => { p.color = e.target.value; touch(); } });

		/* Saving */
		const say = h('div', { className: 'avl-say', role: 'status' });
		const tell = (text, bad) => say.replaceChildren(h('p', { className: bad ? 'avl-error' : '' }, text));
		const save = h('button', { className: 'avl-btn avl-btn--main' }, t.save);
		const tellSaved = () => {
			if (p.status === 'live') say.replaceChildren(h('p', {}, t.saved, ' ', h('a', { href: p.url, target: '_blank', rel: 'noopener' }, cfg.base + p.name)));
			else tell(p.status === 'blocked' ? t.blocked : t.savedDraft);
		};
		const submit = async e => {
			e.preventDefault();
			save.disabled = true; tell(t.saving); wrong = -1;
			try {
				let r = await api(p.id ? '/' + p.id : '', 'POST', { ...p, share });
				pages = pages.some(x => x.id === r.id) ? pages.map(x => x.id === r.id ? r : x) : [...pages, r];
				const first = !p.id;
				if (first) p.id = r.id;
				if (picture) {
					const f = new FormData(); f.append('picture', picture);
					r = await api(`/${r.id}/picture`, 'POST', f);
					picture = null; file.value = '';
					pages = pages.map(x => x.id === r.id ? r : x);
				}
				if (first) { edit(r, true); return; } // Now with "All pages", "Download" and "Delete".
				old = r; Object.assign(p, structuredClone(r));
				dirty = false; share = false;
				nameIn.value = p.name; nameSay.textContent = '';
				pictureDel.hidden = !p.has_pic;
				form.querySelector('.avl-share input')?.replaceWith(shareBox());
				draw(); show();
				tellSaved();
			} catch (err) {
				if (p.id && !old) old = pages.find(x => x.id === p.id);
				tell(err.message, true);
				if (Number.isInteger(err.info.row)) {
					wrong = err.info.row; wrongText = err.message; draw();
					const field = rows.children[wrong]?.querySelector('input[inputmode=url]') || rows.children[wrong]?.querySelector('input,textarea');
					field?.setAttribute('aria-invalid', 'true'); field?.setAttribute('aria-describedby', 'avl-wrong'); field?.focus({ preventScroll: true });
					rows.children[wrong]?.scrollIntoView({ block: 'center' });
				}
				if (err.info.field === 'name') { nameSay.className = 'avl-error'; nameSay.textContent = err.message; nameIn.focus(); }
			}
			save.disabled = false;
		};
		const shareBox = () => h('input', { type: 'checkbox', onchange: e => { share = e.target.checked; } });

		const form = h('form', { className: 'avl-form', onsubmit: submit, noValidate: true },
			h('div', { className: 'avl-part' },
				pages.length ? h('div', {}, btn('← ' + t.back, () => { if (!dirty || confirm(t.leave)) list(); }, 'avl-text')) : h('h2', { style: 'border:0;padding:0' }, t.first),
				h('label', {}, t.name, h('span', { className: 'avl-name' }, h('span', {}, cfg.base), nameIn)), nameSay,
				field(t.title, input(p, 'title', { maxLength: 80 })),
				field(t.about, input(p, 'about', { rows: 3, maxLength: 300 })),
				field(t.kind, h('select', { onchange: e => { p.kind = e.target.value; touch(); } }, Object.entries(cfg.kinds).map(([k, l]) => h('option', { value: k, selected: k === p.kind }, l)))),
				h('div', {}, field(t.picture, file), h('p', { className: 'avl-dim' }, cfg.bp ? t.pictureOwn : ''), pictureDel)),
			h('div', { className: 'avl-part' }, h('h2', {}, t.links), rows,
				h('div', { className: 'avl-do' }, h('span', {}, t.add), addFirst, ['icon', 'head', 'text', 'embed'].map(k => btn(t[k], () => add(k)))),
				h('div', { className: 'avl-do' }, btn(t.paste, () => { paste.hidden = !paste.hidden; if (!paste.hidden) many.focus(); }, 'avl-text'), btn(t.restore, () => backup.click(), 'avl-text'), backup), paste),
			h('div', { className: 'avl-part' }, h('h2', {}, t.looks),
				h('div', { className: 'avl-looks', role: 'radiogroup', ariaLabel: t.looks }, Object.entries(cfg.looks).map(([k, l]) => radio('look', 'look', k, [h('i', { className: 'is-' + k }), l]))),
				h('div', { role: 'radiogroup', ariaLabel: t.shape }, h('p', {}, h('b', {}, t.shape)), h('div', { className: 'avl-do' }, ['round', 'soft', 'square'].map(k => radio('shape', 'shape', k, [t[k]])))),
				check(t.moving, p.moving, v => { p.moving = v; touch(); }),
				h('div', { className: 'avl-do' }, check(t.color, !!p.color, v => { color.disabled = !v; p.color = v ? color.value : ''; touch(); }), color)),
			h('div', { className: 'avl-part' }, h('h2', {}, t.where),
				p.status === 'blocked' ? h('p', { className: 'avl-error' }, t.blocked) : check(t.live, p.status === 'live', v => { p.status = v ? 'live' : 'draft'; touch(); }),
				cfg.bp && check(t.onProfile, p.on_profile, v => { p.on_profile = v; touch(); }),
				cfg.bp && check(t.connect, p.connect, v => { p.connect = v; touch(); }),
				cfg.groups.length || p.group_id ? field(t.group, h('select', { onchange: e => { p.group_id = +e.target.value; touch(); } }, h('option', { value: 0 }, t.noGroup), cfg.groups.map(g => h('option', { value: g.id, selected: g.id === p.group_id }, g.name)))) : '',
				cfg.feed && h('label', { className: 'avl-check avl-share' }, shareBox(), t.share)),
			p.id ? h('div', { className: 'avl-do' },
				btn(t.download, () => saveFile(`links-${p.name}.json`, 'application/json', JSON.stringify((({ version, days, id, ...rest }) => rest)(old), null, 2)), 'avl-text'),
				btn(t.delete, async () => {
					if (!confirm(t.sure)) return;
					try { await api('/' + p.id, 'DELETE'); pages = pages.filter(x => x.id !== p.id); list(); } catch (e) { tell(e.message, true); }
				}, 'avl-text')) : '',
			h('div', { className: 'avl-save' }, save, btn(t.preview, () => peek(true), 'avl-peek'), say));

		/* On a phone the preview opens over the form. */
		const shut = btn(t.close, () => peek(false), 'avl-shut');
		const see = h('div', { className: 'avl-see' }, h('p', { className: 'avl-dim' }, t.preview), frame, shut);
		see.addEventListener('keydown', e => { if (e.key === 'Escape') peek(false); });
		const peek = on => {
			see.classList.toggle('is-open', on); form.inert = on; document.documentElement.classList.toggle('avl-still', on);
			(on ? shut : form.querySelector('.avl-peek')).focus();
		};
		document.documentElement.classList.remove('avl-still');
		draw();
		root.replaceChildren(h('div', { className: 'avl-edit' }, form, see));
		if (filled) dirty = true;
		// The bar with "Save" stands on the page's own ground colour.
		for (let el = root; el; el = el.parentElement) {
			const c = getComputedStyle(el).backgroundColor;
			if (!/^rgba\(.*, 0(\.\d+)?\)$|transparent/.test(c)) { root.style.setProperty('--avl-ground', c); break; }
		}
		if (done) tellSaved(); else root.scrollIntoView({ block: 'nearest' });
		if (!p.id) checkName();
		show();
	};

	addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
	const asked = pages.find(p => p.id === cfg.open);
	asked ? edit(asked) : pages.length || !cfg.may ? list() : edit(null);
})();
