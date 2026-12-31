/* Public link page: counting (totals only, no cookies), players, sharing, reports. */
(() => {
	const body = document.body, api = body.dataset.api;
	const hit = link => navigator.sendBeacon?.(api + '/hit', new Blob([JSON.stringify({ link })], { type: 'application/json' }));

	try { // One view for one browser tab.
		if (!sessionStorage.getItem(api)) { sessionStorage.setItem(api, '1'); hit(''); }
	} catch { hit(''); }

	const opened = e => {
		const el = e.target.closest?.('[data-link]');
		if (!el || (e.type === 'auxclick' && e.button !== 1)) return;
		hit(el.dataset.link);
		if (!el.dataset.play) return;
		const frame = document.createElement('iframe');
		frame.src = el.dataset.play + (el.dataset.play.includes('?') ? '&' : '?') + 'autoplay=1';
		frame.title = el.querySelector('span').textContent;
		frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
		frame.referrerPolicy = 'strict-origin-when-cross-origin';
		el.replaceWith(frame);
		frame.focus();
	};
	document.addEventListener('click', opened);
	document.addEventListener('auxclick', opened);

	const share = document.querySelector('[data-share]');
	share.addEventListener('click', async () => {
		const page = document.querySelector('link[rel=canonical]').href;
		const url = window.avrfLink ? window.avrfLink(page, navigator.share ? 'native' : 'copy', document.title) : page; // AstraVita Referral: a new link for each share.
		if (navigator.share) { navigator.share({ title: document.title, url }).catch(() => {}); return; }
		try { await navigator.clipboard.writeText(url); } catch { prompt('', url); return; }
		const old = share.textContent;
		share.textContent = body.dataset.copied;
		setTimeout(() => { share.textContent = old; }, 2000);
	});

	const form = document.querySelector('[data-report]');
	form.addEventListener('submit', async e => {
		e.preventDefault();
		const say = form.nextElementSibling, thanks = say.textContent;
		form.querySelector('button').disabled = true;
		const ok = await fetch(api + '/report', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ text: form.text.value }) }).then(r => r.ok, () => false);
		say.hidden = false;
		say.textContent = ok ? thanks : body.dataset.failed;
		form.hidden = ok;
		form.querySelector('button').disabled = false;
	});
})();
