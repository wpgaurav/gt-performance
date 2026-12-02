/** Release explicitly optional classic scripts after the interaction has had a paint opportunity. */
(() => {
	let started = false;
	const inputs = ['pointerdown', 'keydown', 'touchstart'];
	const yieldTask = () => window.scheduler?.postTask
		? window.scheduler.postTask(() => {}, { priority: 'background' })
		: new Promise(resolve => setTimeout(resolve, 0));

	async function drain() {
		const scripts = document.querySelectorAll('script[type="text/gtp-delayed"][data-gtp-src]');
		for (const original of scripts) {
			await yieldTask();
			if (!original.isConnected || (original.noModule && 'noModule' in HTMLScriptElement.prototype)) continue;
			await new Promise(resolve => {
				const script = document.createElement('script');
				for (const { name, value } of original.attributes) {
					if (!['type', 'src', 'data-gtp-src', 'async', 'defer'].includes(name)) script.setAttribute(name, value);
				}
				if (original.nonce) script.nonce = original.nonce;
				script.async = false;
				script.onload = script.onerror = resolve;
				script.src = original.dataset.gtpSrc;
				original.replaceWith(script);
			});
		}
	}

	function start() {
		if (started) return;
		started = true;
		clearTimeout(fallback);
		for (const event of inputs) window.removeEventListener(event, start);
		if (document.visibilityState === 'visible') requestAnimationFrame(() => setTimeout(drain, 0));
		else setTimeout(drain, 0);
	}
	const fallback = setTimeout(start, 5000);
	for (const event of inputs) window.addEventListener(event, start, { passive: true });
})();
