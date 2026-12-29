/* Decoration of the public page: letters of the name give way to the pointer, and each look has its own living background.
   Not loaded when the member switches it off; does nothing when the visitor asked for less motion. */
(() => {
	if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
	const body = document.body, look = body.className.match(/look-(\w+)/)?.[1];
	const mouse = { x: innerWidth * .7, y: innerHeight * .3, own: false, last: 0 };
	addEventListener('pointermove', e => { mouse.x = e.clientX; mouse.y = e.clientY; mouse.own = true; mouse.last = performance.now(); }, { passive: true });
	addEventListener('pointerdown', e => { mouse.x = e.clientX; mouse.y = e.clientY; mouse.own = true; mouse.last = performance.now(); }, { passive: true });

	/* The name */
	const h1 = document.querySelector('h1'), letters = [];
	if (h1) {
		const text = h1.textContent;
		const read = document.createElement('span'), show = document.createElement('span');
		read.className = 'avl-read'; read.textContent = text; show.ariaHidden = 'true';
		text.split(/(\s+)/).forEach(part => {
			if (!part.trim()) { show.append(part); return; }
			const word = document.createElement('span'); word.className = 'avl-word';
			const parts = window.Intl?.Segmenter ? [...new Intl.Segmenter().segment(part)].map(s => s.segment) : Array.from(part);
			for (const c of parts) { const i = document.createElement('span'); i.className = 'avl-letter'; i.textContent = c; word.append(i); letters.push({ el: i, x: 0, y: 0, vx: 0, vy: 0 }); }
			show.append(word);
		});
		h1.replaceChildren(read, show);
	}
	let spots = [];
	const measure = () => { // Resting places, without the present shift.
		spots = letters.map(l => { const r = l.el.getBoundingClientRect(); return { x: r.left + r.width / 2 - l.x + scrollX, y: r.top + r.height / 2 - l.y + scrollY }; });
	};
	const moveLetters = () => letters.forEach((l, i) => {
		const dx = spots[i].x - scrollX - mouse.x, dy = spots[i].y - scrollY - mouse.y, d = Math.hypot(dx, dy) || 1;
		const push = mouse.own && performance.now() - mouse.last < 1500 && d < 110 ? (1 - d / 110) * 3 : 0;
		l.vx = (l.vx + dx / d * push - l.x * .12) * .8; l.vy = (l.vy + dy / d * push - l.y * .12) * .8;
		if (Math.abs(l.x) + Math.abs(l.y) + Math.abs(l.vx) + Math.abs(l.vy) < .05) { if (l.x || l.y) { l.x = l.y = l.vx = l.vy = 0; l.el.style.transform = ''; } return; }
		l.x += l.vx; l.y += l.vy;
		l.el.style.transform = `translate(${l.x.toFixed(1)}px,${l.y.toFixed(1)}px) rotate(${(l.x * .7).toFixed(1)}deg)`;
	});

	/* The background */
	const canvas = document.createElement('canvas'), c = canvas.getContext('2d');
	canvas.className = 'avl-sky'; canvas.ariaHidden = 'true'; body.prepend(canvas);
	let W, H, things = [];
	const rnd = (a, b) => a + Math.random() * (b - a);
	const near = (x, y, r) => Math.max(0, 1 - Math.hypot(x - mouse.x, y - mouse.y) / r);
	const looks = {
		/* Stars; the ones near the pointer join into a constellation. */
		night: {
			make: () => Array.from({ length: Math.min(130, W * H / 7000) }, () => ({ x: rnd(0, W), y: rnd(0, H), z: rnd(.3, 1), p: rnd(0, 6) })),
			draw(t) {
				const pts = things.map(s => ({ x: s.x + (W / 2 - mouse.x) * .03 * s.z, y: s.y + (H / 2 - mouse.y) * .03 * s.z, s }));
				for (const { x, y, s } of pts) { c.globalAlpha = .35 + .5 * Math.abs(Math.sin(t / 1400 + s.p)) * s.z; c.fillStyle = s.z > .85 ? '#f0c06a' : '#dfe5ff'; c.beginPath(); c.arc(x, y, s.z * 1.5, 0, 7); c.fill(); }
				const close = pts.filter(p => near(p.x, p.y, 170) > 0); c.strokeStyle = '#f0c06a'; c.lineWidth = 1;
				close.forEach((a, i) => close.slice(i + 1).forEach(b => { const d = Math.hypot(a.x - b.x, a.y - b.y); if (d < 95) { c.globalAlpha = .55 * (1 - d / 95) * near(a.x, a.y, 170) ** .5; c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(b.x, b.y); c.stroke(); } }));
			},
		},
		/* The belt's pattern is woven into the cloth around the pointer. */
		josta: {
			rows: ['1000000010000000', '0100000101000001', '0010001000100010', '0001010010010100', '0000100111001000', '0001010010010100', '0010001000100010', '0100000101000001'],
			make: () => [],
			draw() {
				const s = 9, r = 190; c.fillStyle = '#fff6ec';
				for (let y = Math.floor((mouse.y - r) / s); y * s < mouse.y + r; y++) for (let x = Math.floor((mouse.x - r) / s); x * s < mouse.x + r; x++) {
					if (this.rows[(y % 8 + 8) % 8][(x % 16 + 16) % 16] !== '1') continue;
					const n = near(x * s, y * s, r); if (n > 0) { c.globalAlpha = n * .3; c.fillRect(x * s, y * s, s - 1, s - 1); }
				}
			},
		},
		/* Birch leaves; the pointer is the wind. */
		birch: {
			make: () => Array.from({ length: 16 }, () => ({ x: rnd(0, W), y: rnd(-H, H), s: rnd(6, 11), a: rnd(0, 6), v: rnd(.35, .8), c: ['#6f9b3c', '#c9a227', '#1f6b3a'][Math.floor(rnd(0, 3))] })),
			draw(t) {
				for (const l of things) {
					const n = near(l.x, l.y, 160); l.x += Math.sin(t / 1300 + l.a) * .6 + Math.sign(l.x - mouse.x) * n * 4; l.y += l.v - n * 1.4; l.a += .008 + n * .1;
					if (l.y > H + 20) { l.y = -20; l.x = rnd(0, W); }
					c.save(); c.translate(l.x, l.y); c.rotate(l.a); c.globalAlpha = .5; c.fillStyle = l.c; c.beginPath(); c.moveTo(-l.s, 0); c.quadraticCurveTo(0, -l.s, l.s * 1.3, 0); c.quadraticCurveTo(0, l.s, -l.s, 0); c.fill(); c.restore();
				}
			},
		},
		/* Air bubbles closed in amber. */
		amber: {
			make: () => Array.from({ length: 22 }, () => ({ x: rnd(0, W), y: rnd(0, H), r: rnd(4, 26), v: rnd(.08, .3), p: rnd(0, 6) })),
			draw(t) {
				for (const b of things) {
					const n = near(b.x, b.y, 170); b.y -= b.v + n * 1.2; b.x += Math.sin(t / 2600 + b.p) * .15 + Math.sign(b.x - mouse.x) * n * 1.4;
					if (b.y < -40) { b.y = H + 40; b.x = rnd(0, W); }
					c.globalAlpha = .4; c.strokeStyle = '#fff0c4'; c.lineWidth = 1.5; c.beginPath(); c.arc(b.x, b.y, b.r, 0, 7); c.stroke();
					c.globalAlpha = .16; c.fillStyle = '#fff6da'; c.fill(); c.globalAlpha = .6; c.beginPath(); c.arc(b.x - b.r * .35, b.y - b.r * .35, b.r * .16, 0, 7); c.fill();
				}
			},
		},
		/* Waves that rise towards the pointer. */
		sea: {
			make: () => [0, 1, 2, 3],
			draw(t) {
				for (const i of things) {
					c.globalAlpha = .3; c.fillStyle = ['#a9c8d4', '#8fb6c5', '#a9c8d4', '#c9dbe3'][i]; c.beginPath(); c.moveTo(0, H);
					for (let x = 0; x <= W + 12; x += 12) c.lineTo(x, H - 130 + i * 28 + Math.sin(x / (110 + i * 22) + t / (1500 + i * 350)) * (9 + i * 2) - Math.exp(-(((x - mouse.x) / 130) ** 2)) * 26);
					c.lineTo(W, H); c.fill();
				}
			},
		},
		/* Rye that bends away from the pointer. */
		rye: {
			make: () => Array.from({ length: Math.min(170, Math.floor(W / 8)) }, (_, i) => ({ x: i * 8 + rnd(-3, 3), h: rnd(60, 135), p: rnd(0, .8) })),
			draw(t) {
				for (const s of things) {
					const n = Math.max(0, 1 - Math.abs(s.x - mouse.x) / 130) * Math.max(0, 1 - (H - mouse.y) / 420);
					const lean = Math.sin(t / 1500 + s.x / 160 + s.p) * 9 + Math.sign(s.x - mouse.x) * n * 48, tx = s.x + lean, ty = H - s.h + Math.abs(lean) * .25;
					c.globalAlpha = .38; c.strokeStyle = '#c2a640'; c.lineWidth = 1.4; c.beginPath(); c.moveTo(s.x, H); c.quadraticCurveTo(s.x, H - s.h * .55, tx, ty); c.stroke();
					c.lineWidth = 1; for (let k = 0; k < 5; k++) { const f = 1 - k * .07, x = s.x + lean * f * f, y = H - s.h * f; c.beginPath(); c.moveTo(x - 4, y - 7); c.lineTo(x, y); c.lineTo(x + 4, y - 7); c.stroke(); }
				}
			},
		},
	};
	const now = looks[look];
	const size = () => {
		const k = Math.min(2, devicePixelRatio || 1);
		if (canvas.clientWidth !== W || !things.length || Math.abs(canvas.clientHeight - H) > 120) { W = canvas.clientWidth; H = canvas.clientHeight; canvas.width = W * k; canvas.height = H * k; c.setTransform(k, 0, 0, k, 0, 0); things = now ? now.make() : []; }
		measure();
	};
	let before = 0, run = 0;
	const frame = t => {
		run = requestAnimationFrame(frame);
		if (t - before < 30) return;
		before = t;
		if (!mouse.own || t - mouse.last > 6000) { // Nobody is pointing: a slow walk of its own.
			mouse.own = false; mouse.x += (W * (.5 + .38 * Math.sin(t / 5200)) - mouse.x) * .03; mouse.y += (H * (.5 + .36 * Math.sin(t / 3700)) - mouse.y) * .03;
		}
		c.globalAlpha = 1; c.clearRect(0, 0, W, H);
		now?.draw(t); moveLetters();
	};
	size();
	addEventListener('resize', size); document.fonts?.ready.then(measure);
	document.addEventListener('visibilitychange', () => { cancelAnimationFrame(run); if (!document.hidden) run = requestAnimationFrame(frame); });
	run = requestAnimationFrame(frame);
})();
