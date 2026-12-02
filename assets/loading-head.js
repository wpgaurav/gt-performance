/* Runs in the head of eligible public pages. Both cohorts share the same cached HTML. */
(() => {
	const cfg = JSON.parse(document.currentScript.dataset.gtperfLoading);
	const viewport = matchMedia('(max-width: 782px)').matches ? 'mobile' : 'desktop';
	const consent = typeof window.wp_has_consent !== 'function' || window.wp_has_consent('statistics');
	const sampled = consent && new URL(cfg.endpoint, location.href).origin === location.origin &&
		!navigator.globalPrivacyControl && navigator.doNotTrack !== '1' &&
		document.visibilityState === 'visible' && !document.prerendering && Math.random() < cfg.rate;
	const eligible = cfg.hint && cfg.viewport === viewport;
	let arm = 'observe';
	if (eligible && cfg.mode === 'trial' && sampled) arm = Math.random() < 0.5 ? 'control' : 'hint';
	const active = eligible && (arm === 'hint' || cfg.mode === 'apply');
	const baseline = cfg.existing && !(eligible && (arm === 'control' || cfg.mode === 'omit'));
	if (cfg.hint && (active || baseline)) {
		const link = document.createElement('link');
		link.rel = 'preload';
		link.as = cfg.hint.as;
		if (link.as === 'font') {
			link.type = 'font/woff2';
			link.crossOrigin = 'anonymous';
		} else {
			link.fetchPriority = 'high';
			if (cfg.hint.srcset) link.setAttribute('imagesrcset', cfg.hint.srcset);
			if (cfg.hint.sizes) link.setAttribute('imagesizes', cfg.hint.sizes);
		}
		link.href = cfg.hint.href;
		document.head.appendChild(link);
	}
	if (sampled && window.PerformanceObserver) {
		import(cfg.collector).then(module => module.measure(cfg, viewport, arm)).catch(() => {});
	}
})();