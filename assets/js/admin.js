(function ($) {
	'use strict';

	let overviewChart = null;
	let urlTrendChart = null;
	let cachedLandingPages = [];
	let cachedQueries = [];
	let cachedAiReferral = [];
	let cachedGeoVerified = {};
	let cachedGeoRows = [];
	let cachedActions = [];
	let activeGroup = 'ALL';
	let activeUrlHealthFilter = 'ALL';
	let activeBucket = 'ALL';
	let activeIntent = 'ALL';
	let activeGeoKwBucket = 'ALL';
	let activeGeoKwIntent = 'ALL';
	let activePriority = 'ALL';
	let activeActionStatus = 'ALL';
	let activeActionCroOnly = false;

	const fmtNum = (n) => Number(n || 0).toLocaleString('en-US');
	const escHtml = (str) => String(str ?? '')
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#039;');

	const svgIcons = {
		clicks: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 9 5 12 1.8-5.2L21 14Z"/><path d="M7.2 2.2 8 5.1"/><path d="m5.1 8-2.9-.8"/><path d="M14 4.1 12 6"/><path d="m6 12-1.9 2"/></svg>',
		impressions: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
		ctr: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" x2="5" y1="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
		position: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
		sessions: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
		engaged: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>',
		engRate: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/></svg>',
		revenue: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg>'
	};

	const renderDelta = (val, suffix = '%', absDiff = null, unit = '') => {
		const num = Number(val || 0);
		let absText = '';
		if (absDiff !== null) {
			const diffNum = Number(absDiff || 0);
			const sign = diffNum > 0 ? '+' : '';
			const unitStr = unit ? ` ${unit}` : '';
			absText = ` (${sign}${fmtNum(diffNum)}${unitStr})`;
		}
		if (num > 0) return `<span class="swa-delta-up">+${num}${suffix}${absText} vs kỳ trước</span>`;
		if (num < 0) return `<span class="swa-delta-down">${num}${suffix}${absText} vs kỳ trước</span>`;
		return `<span class="swa-delta-flat">0${suffix}${absText} vs kỳ trước</span>`;
	};

	const showNotice = (msg, type = 'success') => {
		const $box = $('#swa-notice-box');
		$box.removeClass('is-success is-error is-warning')
			.addClass(`is-${type}`)
			.html(msg)
			.slideDown(150);
	};

	const loadDashboard = () => {
		if (!$('#swa-tab-overview').length) return;

		const siteId = $('#swa-site-filter').val() || 0;
		const days = $('#swa-range-filter').val() || 28;

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_get_dashboard_data',
			nonce: swaAdmin.nonce,
			site_id: siteId,
			days: days
		}).done((res) => {
			if (!res.success) {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
				return;
			}
			const data = res.data;
			cachedDashboardData = data;
			cachedConversionBreakdown = Array.isArray(data.conversion_breakdown) ? data.conversion_breakdown : [];
			cachedCtaPageEvents = Array.isArray(data.cta_page_events) ? data.cta_page_events : [];
			cachedTopConverting = Array.isArray(data.behavior?.top_converting) ? data.behavior.top_converting : [];
			if (data.period) {
				$('#swa-period-label').text(`${data.period.start} → ${data.period.end}`);
			}
			renderKPIs(data.kpis, data.deltas, data.prev_kpis || {});
			renderOverviewChart(data.trend || []);
			renderGroupDistribution(data.group_counts || {});
			cachedLandingPages = data.landing_pages || [];
			renderUrlHealthKPIs(cachedLandingPages);
			updateGroupCounts(data.group_counts || {});
			renderLandingPagesTable();
			cachedQueries = data.queries || [];
			cachedAiReferral = data.ai_referral || [];
			cachedGeoVerified = data.geo_verified_keywords || {};
			updateBucketCounts(data.bucket_counts || {});
			renderQueriesTable();
			renderGeoQueriesTable();
			renderOpportunities(data.opportunities || {});
			cachedActions = data.actions || [];
			updatePriorityCounts(data.priority_counts || {});
			renderActionsTable();
			renderPostFixReport(data.post_fix_report || {});
			renderGa4CtaOverviewKPIs(
				data.behavior?.events || [],
				data.behavior?.all_events || [],
				data.behavior?.prev_events || [],
				data.behavior?.prev_all_events || []
			);
			renderBehaviorTab(data.behavior || {});
			renderContentTab(data.content_performance || {}, data.content_clusters || [], data.content_audit || [], data.content_audit_at || '');
			renderTechnicalTab(data.technical_audit || {}, data.annotations || []);
			renderGeoTab(data.ai_referral || [], data.geo_audit || {}, data.geo_prompts || [], data.geo_visibility || {});
			renderGeoPhase4(data.geo_phase4_audit || {}, data.geo_crawl_report || {});
			renderGeoPhase5(data.geo_phase5 || {});
			renderRoadmapTab(data.roadmap || {});
		}).fail(() => {
			showNotice(swaAdmin.i18n.errorGeneric, 'error');
		});
	};

	const renderKPIs = (k, d, p = {}) => {
		const diff = (key) => Number(k[key] || 0) - Number(p[key] || 0);

		const gscCards = [
			{ title: 'Lượt nhấp GSC', value: fmtNum(k.clicks), delta: renderDelta(d.clicks, '%', diff('clicks'), 'lượt nhấp'), icon: svgIcons.clicks, tone: '' },
			{ title: 'Lượt hiển thị GSC', value: fmtNum(k.impressions), delta: renderDelta(d.impressions, '%', diff('impressions'), 'hiển thị'), icon: svgIcons.impressions, tone: '' },
			{ title: 'CTR GSC', value: `${k.ctr}%`, delta: renderDelta(d.ctr, ' đ%'), icon: svgIcons.ctr, tone: 'amber' },
			{ title: 'Vị trí TB', value: k.position > 0 ? k.position : '—', delta: renderDelta(d.position, ' vị trí'), icon: svgIcons.position, tone: 'amber' }
		];

		const topConvItem = cachedConversionBreakdown[0] || null;
		const topConvPage = topConvItem
			? `${topConvItem.page_path} (${topConvItem.event_name})`
			: (cachedTopConverting[0] ? `${cachedTopConverting[0].path}` : '');
		const convSubHtml = topConvPage
			? `<div style="font-size:11px;color:#0f766e;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escHtml(topConvPage)}">Top: <strong>${escHtml(topConvPage)}</strong> · Xem chi tiết →</div>`
			: '<div style="font-size:11px;color:#64748b;margin-top:4px;">Bấm để xem theo Trang & Event →</div>';

		const ga4Cards = [
			{ title: 'Phiên tự nhiên (GA4)', value: fmtNum(k.sessions), delta: renderDelta(d.sessions, '%', diff('sessions'), 'phiên'), icon: svgIcons.sessions, tone: 'emerald' },
			{ title: 'Phiên tương tác', value: fmtNum(k.engaged_sessions), delta: renderDelta(d.engaged, '%', diff('engaged_sessions'), 'phiên'), icon: svgIcons.engaged, tone: 'emerald' },
			{ title: 'Tỷ lệ tương tác', value: `${k.engagement_rate}%`, delta: renderDelta(d.engagement_rate, ' đ%'), icon: svgIcons.engRate, tone: '' },
			{ id: 'swa-conv-kpi-card', title: 'Chuyển đổi / Doanh thu', value: `${fmtNum(k.key_events)} / $${fmtNum(k.revenue)}`, delta: renderDelta(d.key_events, '%', diff('key_events'), 'chuyển đổi'), extra: convSubHtml, icon: svgIcons.revenue, tone: 'amber' }
		];

		const buildHtml = (list) => list.map((c) => `
			<div class="swa-kpi-card" ${c.id ? `id="${c.id}" style="cursor:pointer;" title="Bấm để xem chi tiết Trang & Event chuyển đổi"` : ''}>
				<div class="swa-kpi-top">
					<span class="swa-kpi-title">${c.title}</span>
					<span class="swa-kpi-icon ${c.tone ? 'swa-kpi-icon--' + c.tone : ''}" aria-hidden="true">${c.icon}</span>
				</div>
				<div class="swa-kpi-value">${c.value}</div>
				<div class="swa-kpi-delta">${c.delta}</div>
				${c.extra || ''}
			</div>
		`).join('');

		$('#swa-gsc-kpis').html(buildHtml(gscCards));
		$('#swa-ga4-kpis').html(buildHtml(ga4Cards));
	};

	const classifyGa4Events = (events = []) => {
		const eventCatalog = {
			whatsapp_click: { label: 'Bấm nút WhatsApp', cat: 'WhatsApp', isCta: true },
			click_tawkto: { label: 'Bấm nút Tawk.to', cat: 'Tawk.to', isCta: true },
			phone_call_click: { label: 'Bấm nút Gọi điện', cat: 'Gọi điện', isCta: true },
			phone_click: { label: 'Bấm nút Gọi điện', cat: 'Gọi điện', isCta: true },
			call_click: { label: 'Bấm nút Gọi điện', cat: 'Gọi điện', isCta: true },
			submit_booking_tour_car: { label: 'Đặt Tours / Cars', cat: 'Đặt Tours / Cars', isCta: true },
			booking_submit: { label: 'Gửi đơn Đặt tour', cat: 'Đặt tour', isCta: true },
			begin_checkout: { label: 'Bắt đầu đặt tour (Checkout)', cat: 'Đặt tour', isCta: true },
			purchase: { label: 'Hoàn tất đặt tour', cat: 'Đặt tour', isCta: true },
			contact_form_submit: { label: 'Gửi Form liên hệ', cat: 'Form', isCta: true },
			submit_gravity_form: { label: 'Gửi Gravity Form', cat: 'Form', isCta: true },
			form_submit: { label: 'Gửi Form trên web', cat: 'Form', isCta: true },
			generate_lead: { label: 'Tạo Lead (Chuyển đổi)', cat: 'Form', isCta: true },
			cta_click: { label: 'Bấm nút CTA', cat: 'CTA', isCta: true },
			click: { label: 'Click link ra ngoài (GA4 tự đo)', cat: 'CTA', isCta: true },
			form_start: { label: 'Bắt đầu điền Form (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false },
			page_view: { label: 'Xem trang (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false },
			session_start: { label: 'Bắt đầu phiên (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false },
			first_visit: { label: 'Lần đầu truy cập (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false },
			user_engagement: { label: 'Tương tác phiên (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false },
			scroll: { label: 'Cuộn trang 90% (GA4 mặc định)', cat: 'Mặc định GA4', isCta: false }
		};
		const catTotals = { 'WhatsApp': 0, 'Tawk.to': 0, 'Gọi điện': 0, 'Form': 0, 'Đặt Tours / Cars': 0, 'Đặt tour': 0, 'CTA': 0 };
		const catKeyEvents = { 'WhatsApp': 0, 'Tawk.to': 0, 'Gọi điện': 0, 'Form': 0, 'Đặt Tours / Cars': 0, 'Đặt tour': 0, 'CTA': 0 };
		const catEventNames = { 'WhatsApp': [], 'Tawk.to': [], 'Gọi điện': [], 'Form': [], 'Đặt Tours / Cars': [], 'Đặt tour': [], 'CTA': [] };
		const waRegex = /(whatsapp|wa[._-]?me)/i;
		const tawkRegex = /tawk/i;
		const formRegex = /(gravity|form_submit|contact_form|generate_lead)/i;
		const bookingTourCarRegex = /booking_tour_car/i;
		const ctaRegex = /(whatsapp|tawk|gravity|booking_tour_car|phone|call|tel|cta|form_submit|lead|book|checkout|purchase|contact)/i;

		const mappedEvents = (Array.isArray(events) ? events : []).map((ev) => {
			let meta = eventCatalog[ev.event_name];
			if (!meta) {
				const ename = String(ev.event_name || '');
				if (waRegex.test(ename)) {
					meta = { label: `Click WhatsApp (${ename})`, cat: 'WhatsApp', isCta: true };
				} else if (tawkRegex.test(ename)) {
					meta = { label: `Click Tawk.to (${ename})`, cat: 'Tawk.to', isCta: true };
				} else if (formRegex.test(ename)) {
					meta = { label: `Gửi Form (${ename})`, cat: 'Form', isCta: true };
				} else if (bookingTourCarRegex.test(ename)) {
					meta = { label: `Đặt Tours / Cars (${ename})`, cat: 'Đặt Tours / Cars', isCta: true };
				} else {
					const isCta = ctaRegex.test(ename) || Number(ev.key_events || 0) > 0;
					meta = { label: ename, cat: isCta ? 'CTA' : 'Khác', isCta };
				}
			}
			if (catTotals[meta.cat] !== undefined) {
				catTotals[meta.cat] += Number(ev.event_count || 0);
				catKeyEvents[meta.cat] += Number(ev.key_events || 0);
				if (ev.event_name && !catEventNames[meta.cat].includes(ev.event_name)) {
					catEventNames[meta.cat].push(ev.event_name);
				}
			}
			return { ...ev, meta };
		});
		return { catTotals, catKeyEvents, catEventNames, mappedEvents };
	};

	const renderGa4CtaOverviewKPIs = (events = [], allEvents = [], prevEvents = [], prevAllEvents = []) => {
		const $grid = $('#swa-ga4-cta-kpis');
		if (!$grid.length) return;
		const org = classifyGa4Events(events);
		const all = classifyGa4Events(allEvents);
		const prevOrg = classifyGa4Events(prevEvents);
		const prevAll = classifyGa4Events(prevAllEvents);

		const mergeNames = (a, b) => [...new Set([...(a || []), ...(b || [])])];

		const cards = [
			{ cat: 'WhatsApp', title: 'WhatsApp / Chat', orgCount: org.catTotals['WhatsApp'], prevOrgCount: prevOrg.catTotals['WhatsApp'], allCount: all.catTotals['WhatsApp'], prevAllCount: prevAll.catTotals['WhatsApp'], ke: org.catKeyEvents['WhatsApp'] || all.catKeyEvents['WhatsApp'], names: mergeNames(org.catEventNames['WhatsApp'], all.catEventNames['WhatsApp']), tone: 'emerald', icon: svgIcons.sessions },
			{ cat: 'Tawk.to', title: 'Tawk.to / Chat', orgCount: org.catTotals['Tawk.to'], prevOrgCount: prevOrg.catTotals['Tawk.to'], allCount: all.catTotals['Tawk.to'], prevAllCount: prevAll.catTotals['Tawk.to'], ke: org.catKeyEvents['Tawk.to'] || all.catKeyEvents['Tawk.to'], names: mergeNames(org.catEventNames['Tawk.to'], all.catEventNames['Tawk.to']), tone: '', icon: svgIcons.clicks },
			{ cat: 'Form', title: 'Gravity Form', orgCount: org.catTotals['Form'], prevOrgCount: prevOrg.catTotals['Form'], allCount: all.catTotals['Form'], prevAllCount: prevAll.catTotals['Form'], ke: org.catKeyEvents['Form'] || all.catKeyEvents['Form'], names: mergeNames(org.catEventNames['Form'], all.catEventNames['Form']), tone: 'amber', icon: svgIcons.engRate },
			{ cat: 'Đặt Tours / Cars', title: 'Đặt Tours / Cars', orgCount: org.catTotals['Đặt Tours / Cars'], prevOrgCount: prevOrg.catTotals['Đặt Tours / Cars'], allCount: all.catTotals['Đặt Tours / Cars'], prevAllCount: prevAll.catTotals['Đặt Tours / Cars'], ke: org.catKeyEvents['Đặt Tours / Cars'] || all.catKeyEvents['Đặt Tours / Cars'], names: mergeNames(org.catEventNames['Đặt Tours / Cars'], all.catEventNames['Đặt Tours / Cars']), tone: 'emerald', icon: svgIcons.revenue }
		];

		$grid.html(cards.map((c) => {
			const diff = c.allCount - c.prevAllCount;
			const pct = c.prevAllCount > 0 ? Math.round(((diff / c.prevAllCount) * 1000)) / 10 : (c.allCount > 0 ? 100 : 0);
			const sign = diff > 0 ? '+' : '';
			const pctSign = pct > 0 ? '+' : '';
			const cls = diff > 0 ? 'swa-delta-up' : (diff < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const prevLine = `Kỳ trước: <strong>${fmtNum(c.prevAllCount)}</strong> · <span class="${cls}">${pctSign}${pct}% (${sign}${fmtNum(diff)})</span>`;
			const keTxt = c.ke > 0 ? ` · <span class="swa-delta-up">${fmtNum(c.ke)} chuyển đổi</span>` : '';
			const seoSub = `Organic Search: <strong class="${c.orgCount > 0 ? 'swa-delta-up' : ''}">${fmtNum(c.orgCount)}</strong> <span style="color:var(--swa-color-muted-fg);">(Kỳ trước: ${fmtNum(c.prevOrgCount)})</span>${keTxt}`;
			return `
				<div class="swa-kpi-card swa-cta-overview-card" data-ctacat="${escHtml(c.cat)}" style="cursor:pointer;" title="Bấm để xem danh sách các trang được click bên dưới">
					<div class="swa-kpi-top">
						<span class="swa-kpi-title">${escHtml(c.title)}</span>
						<span class="swa-kpi-icon ${c.tone ? 'swa-kpi-icon--' + c.tone : ''}" aria-hidden="true">${c.icon}</span>
					</div>
					<div class="swa-kpi-value">${fmtNum(c.allCount)} <span style="font-size:13.5px;font-weight:600;color:#475569;">lần click</span></div>
					<div class="swa-kpi-delta" style="margin-bottom:2px;">${prevLine}</div>
					<div class="swa-kpi-delta">${seoSub}</div>
				</div>
			`;
		}).join(''));
	};

	let activeCtaCatFilter = 'ALL';
	const renderCtaPagesSection = (catFilter = activeCtaCatFilter, shouldScroll = false) => {
		activeCtaCatFilter = catFilter || 'ALL';
		const $card = $('#swa-cta-pages-card');
		if (!$card.length) return;

		$('#swa-cta-cat-pills .swa-pill').removeClass('is-active');
		$(`#swa-cta-cat-pills .swa-pill[data-ctacat="${activeCtaCatFilter}"]`).addClass('is-active');

		const { mappedEvents } = classifyGa4Events(cachedCtaPageEvents);
		const filtered = mappedEvents.filter((r) => {
			if (activeCtaCatFilter === 'ALL') return true;
			if (activeCtaCatFilter === 'CTA') return r.meta.cat === 'CTA' || r.meta.cat === 'Đặt tour';
			return r.meta.cat === activeCtaCatFilter;
		});

		const catTitleMap = {
			ALL: 'Tất cả Sự kiện Tương tác GA4',
			WhatsApp: 'WhatsApp / Chat',
			'Tawk.to': 'Tawk.to / Chat',
			Form: 'Gravity Form',
			'Đặt Tours / Cars': 'Đặt Tours / Cars',
			CTA: 'Đặt tour / CTA khác'
		};
		$('#swa-cta-pages-title').text(`Thống kê các Trang được click — ${catTitleMap[activeCtaCatFilter] || activeCtaCatFilter}`);
		$('#swa-cta-pages-sub').text(`Hiển thị ${filtered.length} dòng dữ liệu theo URL (tất cả nguồn truy cập + tách riêng Organic Search).`);

		if (!filtered.length) {
			$('#swa-cta-pages-tbody').html(`
				<tr><td colspan="7" style="color:var(--swa-color-muted);">
					Chưa có dữ liệu phân bổ theo từng URL cho nhóm này (nếu sự kiện vừa phát sinh ở Realtime trong vài phút gần đây, GA4 cần 2–12 giờ để phân bổ về từng đường dẫn trang; hãy bấm <strong>Đồng bộ ngay</strong> sau).
				</td></tr>
			`);
		} else {
			$('#swa-cta-pages-tbody').html(filtered.map((r) => {
				const times = Array.isArray(r.click_times) ? r.click_times : [];
				const lastClick = r.last_clicked_at || times[0] || '';
				const extraHint = times.length > 1
					? `<div style="font-size:11px;color:var(--swa-color-muted);" title="${escHtml(times.join(', '))}">+${times.length - 1} mốc gần đây (rê chuột để xem)</div>`
					: '';
				return `
				<tr>
					<td><strong>${escHtml(r.page_path || '/')}</strong></td>
					<td>
						<span class="swa-badge swa-badge--A">${escHtml(r.meta.cat)}</span>
						<code style="font-size:11px;margin-left:4px;">${escHtml(r.event_name)}</code>
					</td>
					<td style="white-space:nowrap;">${lastClick ? `<span style="font-size:12px;">${escHtml(lastClick)}</span>${extraHint}` : '<span style="color:var(--swa-color-muted);">—</span>'}</td>
					<td class="is-num"><strong>${fmtNum(r.event_count)}</strong></td>
					<td class="is-num">${fmtNum(r.organic_count)}</td>
					<td class="is-num">${fmtNum(r.key_events)}</td>
					<td class="is-num">${fmtNum(r.users)}</td>
				</tr>
				`;
			}).join(''));
		}

		$card.show();
		if (shouldScroll) {
			$('html, body').animate({ scrollTop: Math.max(0, $card.offset().top - 48) }, 320);
		}
	};

	$(document).on('click', '.swa-cta-overview-card', function () {
		const cat = $(this).data('ctacat') || 'ALL';
		renderCtaPagesSection(cat, true);
	});

	$(document).on('click', '#swa-cta-cat-pills .swa-pill', function () {
		renderCtaPagesSection($(this).data('ctacat') || 'ALL', false);
	});

	const isUrlHealthMatch = (row, key) => {
		const pos = Number(row.position || 0);
		const prevPos = Number(row.prev_position || 0);
		const clicksDiff = Number(row.clicks_diff || 0);
		if (key === 'top10') return pos > 0 && pos <= 10;
		if (key === 'out_top10') return prevPos > 0 && prevPos <= 10 && (pos > 10 || pos === 0);
		if (key === 'growing') return clicksDiff > 0;
		if (key === 'declining') return clicksDiff < 0;
		return true;
	};

	const renderUrlHealthKPIs = (pages = []) => {
		let top10 = 0;
		let prevTop10 = 0;
		let outTop10 = 0;
		let growing = 0;
		let declining = 0;
		const total = pages.length;

		pages.forEach((row) => {
			const pos = Number(row.position || 0);
			const prevPos = Number(row.prev_position || 0);
			const clicksDiff = Number(row.clicks_diff || 0);
			if (pos > 0 && pos <= 10) top10++;
			if (prevPos > 0 && prevPos <= 10) prevTop10++;
			if (prevPos > 0 && prevPos <= 10 && (pos > 10 || pos === 0)) outTop10++;
			if (clicksDiff > 0) growing++;
			if (clicksDiff < 0) declining++;
		});

		const top10Diff = top10 - prevTop10;
		const top10DeltaHtml = top10Diff > 0
			? `<span class="swa-delta-up">+${fmtNum(top10Diff)} URL vs kỳ trước</span>`
			: (top10Diff < 0
				? `<span class="swa-delta-down">${fmtNum(top10Diff)} URL vs kỳ trước</span>`
				: `<span class="swa-delta-flat">0 URL vs kỳ trước</span>`);

		const cards = [
			{
				key: 'top10',
				title: 'URL nằm trong Top 10',
				value: fmtNum(top10),
				delta: top10DeltaHtml,
				icon: svgIcons.position,
				tone: 'emerald'
			},
			{
				key: 'out_top10',
				title: 'URL vừa Out Top 10',
				value: fmtNum(outTop10),
				delta: `<span class="${outTop10 > 0 ? 'swa-delta-down' : 'swa-delta-flat'}">Từ Top 1–10 rớt xuống &gt;10 so cùng kỳ</span>`,
				icon: svgIcons.position,
				tone: 'amber'
			},
			{
				key: 'growing',
				title: 'URL đang tăng (Clicks)',
				value: fmtNum(growing),
				delta: `<span class="swa-delta-up">${total > 0 ? Math.round((growing / total) * 100) : 0}% tổng số URL theo dõi</span>`,
				icon: svgIcons.clicks,
				tone: 'emerald'
			},
			{
				key: 'declining',
				title: 'URL đang giảm (Clicks)',
				value: fmtNum(declining),
				delta: `<span class="${declining > 0 ? 'swa-delta-down' : 'swa-delta-flat'}">${total > 0 ? Math.round((declining / total) * 100) : 0}% tổng số URL theo dõi</span>`,
				icon: svgIcons.clicks,
				tone: 'amber'
			}
		];

		$('#swa-url-health-kpis').html(cards.map((c) => `
			<div class="swa-kpi-card swa-url-health-card ${activeUrlHealthFilter === c.key ? 'is-active' : ''}" data-url-health="${c.key}" style="cursor:pointer;${activeUrlHealthFilter === c.key ? 'border-color:var(--swa-color-primary);box-shadow:0 0 0 2px rgba(37,99,235,0.15);' : ''}">
				<div class="swa-kpi-top">
					<span class="swa-kpi-title">${c.title}</span>
					<span class="swa-kpi-icon ${c.tone ? 'swa-kpi-icon--' + c.tone : ''}" aria-hidden="true">${c.icon}</span>
				</div>
				<div class="swa-kpi-value">${c.value}</div>
				<div class="swa-kpi-delta">${c.delta}</div>
			</div>
		`).join(''));
	};

	const renderGroupDistribution = (counts) => {
		const total = Math.max(1, Number(counts.ALL || 0));
		const defs = [
			{ code: 'A', label: 'Nhóm A – Tăng trưởng' },
			{ code: 'B', label: 'Nhóm B – Có tiềm năng' },
			{ code: 'C', label: 'Nhóm C – Đang suy giảm' },
			{ code: 'D', label: 'Nhóm D – Kém chất lượng' },
			{ code: 'E', label: 'Nhóm E – Không hiệu suất' },
			{ code: 'S', label: 'Ổn định' }
		];

		const html = defs.map((d) => {
			const c = Number(counts[d.code] || 0);
			const pct = counts.ALL ? Math.round((c / total) * 100) : 0;
			return `
				<div class="swa-dist-item">
					<div class="swa-dist-meta">
						<span>${d.label}</span>
						<span class="swa-dist-count">${c} (${pct}%)</span>
					</div>
					<div class="swa-dist-bar">
						<div class="swa-dist-fill swa-dist-fill--${d.code}" style="width:${pct}%"></div>
					</div>
				</div>
			`;
		}).join('');

		$('#swa-group-distribution').html(html);
	};

	const renderOverviewChart = (trend) => {
		const ctx = document.getElementById('swa-overview-chart');
		if (!ctx) return;

		if (overviewChart) overviewChart.destroy();

		overviewChart = new Chart(ctx, {
			type: 'line',
			data: {
				labels: trend.map((r) => r.metric_date),
				datasets: [
					{
						label: 'Lượt nhấp GSC',
						data: trend.map((r) => Number(r.clicks)),
						borderColor: '#1E40AF',
						backgroundColor: 'rgba(30, 64, 175, 0.08)',
						borderWidth: 2,
						pointRadius: 2,
						fill: true,
						tension: 0.3,
						yAxisID: 'y'
					},
					{
						label: 'Phiên tự nhiên GA4',
						data: trend.map((r) => Number(r.sessions)),
						borderColor: '#059669',
						backgroundColor: 'rgba(5, 150, 105, 0.06)',
						borderWidth: 2,
						pointRadius: 2,
						tension: 0.3,
						yAxisID: 'y'
					},
					{
						label: 'Lượt hiển thị GSC',
						data: trend.map((r) => Number(r.impressions)),
						borderColor: '#D97706',
						borderDash: [4, 4],
						borderWidth: 1.8,
						pointRadius: 0,
						tension: 0.3,
						yAxisID: 'y1'
					}
				]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				interaction: { mode: 'index', intersect: false },
				plugins: {
					legend: {
						labels: { font: { family: "'Fira Sans', sans-serif", size: 12 } }
					}
				},
				scales: {
					x: { ticks: { font: { family: "'Fira Code', monospace", size: 11 } }, grid: { display: false } },
					y: { type: 'linear', position: 'left', beginAtZero: true, ticks: { font: { family: "'Fira Code', monospace", size: 11 } } },
					y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { font: { family: "'Fira Code', monospace", size: 11 } } }
				}
			}
		});
	};

	const updateGroupCounts = (counts) => {
		$('#swa-group-pills .swa-pill').each(function () {
			const g = $(this).data('group');
			$(this).find('.count').text(counts[g] || 0);
		});
	};

	const renderLandingPagesTable = () => {
		const query = ($('#swa-url-search').val() || '').toLowerCase().trim();
		const filtered = cachedLandingPages.filter((row) => {
			if (activeGroup !== 'ALL' && row.group_code !== activeGroup) return false;
			if (activeUrlHealthFilter !== 'ALL' && !isUrlHealthMatch(row, activeUrlHealthFilter)) return false;
			if (query && !row.url.toLowerCase().includes(query) && !row.path.toLowerCase().includes(query)) return false;
			return true;
		});

		const $tbody = $('#swa-lp-tbody');
		if (!filtered.length) {
			$tbody.html(`<tr><td colspan="10">${swaAdmin.i18n.noData}</td></tr>`);
			return;
		}

		const fmtCellDelta = (pct, diff) => {
			const p = Number(pct || 0);
			const d = Number(diff || 0);
			const cls = d > 0 ? 'swa-delta-up' : (d < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const pSign = p > 0 ? '+' : '';
			const dSign = d > 0 ? '+' : '';
			return `<small class="${cls}">${pSign}${p}% (${dSign}${fmtNum(d)})</small>`;
		};

		const fmtPosDelta = (diff) => {
			const d = Number(diff || 0);
			if (d === 0) return '<small class="swa-delta-flat">0 pos</small>';
			const cls = d > 0 ? 'swa-delta-up' : 'swa-delta-down';
			const sign = d > 0 ? '+' : '';
			return `<small class="${cls}">${sign}${d} pos</small>`;
		};

		const rowsHtml = filtered.map((r) => `
			<tr>
				<td class="swa-url-cell">
					<a href="${r.url}" target="_blank" rel="noopener noreferrer">${r.path || r.url}</a>
					<div class="swa-url-full">${r.url}</div>
					<div style="margin-top:3px;font-size:11px;color:var(--swa-color-muted);">
						<span>Focus KW: <strong style="color:${r.primary_keyword ? '#0f766e' : '#94a3b8'};">${escHtml(r.primary_keyword || 'Chưa có Focus KW')}</strong></span>
					</div>
				</td>
				<td class="is-num"><strong>${fmtNum(r.clicks)}</strong><br>${fmtCellDelta(r.clicks_delta, r.clicks_diff)}</td>
				<td class="is-num"><strong>${fmtNum(r.impressions)}</strong><br>${fmtCellDelta(r.impressions_delta, r.impressions_diff)}</td>
				<td class="is-num">${r.ctr}%</td>
				<td class="is-num"><strong>${r.position > 0 ? r.position : '—'}</strong><br>${r.position > 0 ? fmtPosDelta(r.position_diff) : ''}</td>
				<td class="is-num"><strong>${fmtNum(r.sessions)}</strong><br>${fmtCellDelta(r.sessions_delta, r.sessions_diff)}</td>
				<td class="is-num">${r.engagement_rate}%</td>
				<td class="is-num">${fmtNum(r.key_events)}</td>
				<td>
					<span class="swa-badge swa-badge--${r.group_code}" title="${r.group_reason}">
						${r.group_label}
					</span>
				</td>
				<td style="text-align:center; white-space:nowrap;">
					<button type="button" class="swa-btn swa-btn--secondary swa-view-trend-btn" style="height:28px;padding:0 9px;font-size:11.5px;" data-id="${r.id}" data-url="${r.url}">
						Chart
					</button>
					<button type="button" class="swa-btn swa-btn--secondary swa-jump-queries-btn" style="height:28px;padding:0 9px;font-size:11.5px;" data-path="${r.path}" title="Xem từ khóa của URL này">
						Queries
					</button>
					<button type="button" class="swa-btn swa-btn--primary swa-ctr-scan-btn" style="height:28px;padding:0 9px;font-size:11.5px;" data-url="${escHtml(r.url)}" title="Quét trang & gợi ý tăng CTR">
						Tăng CTR
					</button>
					<button type="button" class="swa-btn swa-btn--secondary swa-quick-task-btn" style="height:28px;padding:0 9px;font-size:11.5px;" data-url="${r.url}" data-title="Tối ưu URL: ${r.path}" data-priority="${r.group_code === 'C' ? 'P1' : 'P2'}" data-evidence="Clicks: ${r.clicks} (${r.clicks_delta}%), Pos: ${r.position}, Org. Sessions: ${r.sessions}" data-clicks="${r.clicks}" data-pos="${r.position}" data-sessions="${r.sessions}" title="Tạo SEO Task từ URL này">
						+ Task
					</button>
				</td>
			</tr>
		`).join('');

		$tbody.html(rowsHtml);
	};

	const updateBucketCounts = (counts) => {
		$('#swa-query-bucket-pills .swa-pill').each(function () {
			const b = $(this).data('bucket');
			$(this).find('.count').text(counts[b] || 0);
		});
	};

	const renderQueriesTable = () => {
		const qFilter = ($('#swa-query-search').val() || '').toLowerCase().trim();
		const filtered = cachedQueries.filter((r) => {
			if (activeBucket !== 'ALL' && !(r.buckets || []).includes(activeBucket)) return false;
			if (activeIntent !== 'ALL' && r.intent !== activeIntent) return false;
			if (qFilter && !r.query.toLowerCase().includes(qFilter) && !r.page_url.toLowerCase().includes(qFilter)) return false;
			return true;
		});

		const $tbody = $('#swa-queries-tbody');
		if (!filtered.length) {
			$tbody.html('<tr><td colspan="8">Chưa có dữ liệu từ khóa phù hợp. Hãy bấm Sync Now để kéo dữ liệu Query từ GSC.</td></tr>');
			return;
		}

		const intentLabels = {
			transactional: { text: 'Đặt tour / Mua hàng', title: 'Transactional — Người dùng có ý định đặt tour, mua vé hoặc thuê xe' },
			commercial: { text: 'Cân nhắc / So sánh', title: 'Commercial — Người dùng đang so sánh, tìm dịch vụ tốt nhất' },
			informational: { text: 'Tìm thông tin', title: 'Informational — Người dùng đang tìm hiểu, đọc hướng dẫn' },
			navigational: { text: 'Tìm thương hiệu', title: 'Navigational — Người dùng tìm đích danh thương hiệu / website' }
		};

		const bucketLabels = {
			top1_3: 'Top 1–3',
			top4_10: 'Top 4–10',
			top11_20: 'Top 11–20',
			top21_50: 'Top 21–50',
			low_ctr: 'CTR thấp',
			dropped: 'Clicks giảm'
		};

		const rows = filtered.slice(0, 300).map((r) => {
			const cSign = r.clicks_diff > 0 ? '+' : '';
			const cCls = r.clicks_diff > 0 ? 'swa-delta-up' : (r.clicks_diff < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const iDiff = Number(r.impressions_diff || 0);
			const iDelta = Number(r.impressions_delta || 0);
			const iSign = iDiff > 0 ? '+' : '';
			const iCls = iDiff > 0 ? 'swa-delta-up' : (iDiff < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const ctrDiff = Number(r.ctr_diff || 0);
			const ctrSign = ctrDiff > 0 ? '+' : '';
			const ctrCls = ctrDiff > 0 ? 'swa-delta-up' : (ctrDiff < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const pSign = r.position_diff > 0 ? '+' : '';
			const pCls = r.position_diff > 0 ? 'swa-delta-up' : (r.position_diff < 0 ? 'swa-delta-down' : 'swa-delta-flat');
			const prevPosTxt = Number(r.prev_position || 0) > 0 ? r.prev_position : '—';
			const intentMeta = intentLabels[r.intent] || { text: r.intent, title: '' };
			const bucketText = (r.buckets || []).map((b) => bucketLabels[b] || b).join(', ') || 'Bình thường';
			const statusBadge = r.is_cannibal
				? `<span class="swa-cannibal-badge" title="Cùng từ khóa xuất hiện trên ${r.competing_count} URL">Trùng từ khóa (${r.competing_count} URL)</span>`
				: `<span class="swa-badge swa-badge--S">${bucketText}</span>`;

			return `
				<tr>
					<td><strong>${r.query}</strong></td>
					<td><span class="swa-intent-badge swa-intent--${r.intent}" title="${intentMeta.title}">${intentMeta.text}</span></td>
					<td class="swa-url-cell"><a href="${r.page_url}" target="_blank" rel="noopener noreferrer">${r.page_path}</a></td>
					<td class="is-num"><strong>${fmtNum(r.clicks)}</strong><br><small style="color:var(--swa-color-muted-fg);font-weight:500;">Kỳ trước: ${fmtNum(r.prev_clicks || 0)}</small><br><small class="${cCls}">${r.clicks_delta >= 0 ? '+' : ''}${r.clicks_delta}% (${cSign}${fmtNum(r.clicks_diff)})</small></td>
					<td class="is-num"><strong>${fmtNum(r.impressions)}</strong><br><small style="color:var(--swa-color-muted-fg);font-weight:500;">Kỳ trước: ${fmtNum(r.prev_impressions || 0)}</small><br><small class="${iCls}">${iDelta >= 0 ? '+' : ''}${iDelta}% (${iSign}${fmtNum(iDiff)})</small></td>
					<td class="is-num"><strong>${r.ctr}%</strong><br><small style="color:var(--swa-color-muted-fg);font-weight:500;">Kỳ trước: ${Number(r.prev_ctr || 0)}%</small><br><small class="${ctrCls}">${ctrSign}${ctrDiff}%</small></td>
					<td class="is-num"><strong>${r.position}</strong><br><small style="color:var(--swa-color-muted-fg);font-weight:500;">Kỳ trước: ${prevPosTxt}</small><br><small class="${pCls}">${pSign}${r.position_diff} pos</small></td>
					<td>${statusBadge}</td>
				</tr>
			`;
		}).join('');

		$tbody.html(rows);
	};

	const renderGeoQueriesTable = () => {
		const $tbody = $('#swa-geo-queries-tbody');
		if (!$tbody.length) return;

		// Map GA4 landing page metrics by normalized path
		const lpByPath = {};
		(cachedLandingPages || []).forEach((lp) => {
			if (lp && lp.path) lpByPath[lp.path] = lp;
		});

		const commercialAiRx = /\b(best|top|vs|versus|compare|comparison|review|reviews|worth|recommend|recommended|alternative|alternatives|cheapest|luxury|budget)\b|(so sánh|tốt nhất|nên đi|có nên|đánh giá|gợi ý|top\s+\d+)/i;
		const planningRx = /\b(best time|time to visit|weather|when to|itinerary|guide|tips|plan|planning|schedule|season|month|january|february|march|april|may|june|july|august|september|october|november|december|things to do|how to get|where to stay)\b|(lịch trình|kinh nghiệm|hướng dẫn|thời tiết|mùa nào|tháng|khi nào|cẩm nang|lập kế hoạch)/i;
		const factDataRx = /\b(price|prices|cost|ticket|tickets|fee|fees|hours|open|opening|distance|how far|how much|how many|how long|duration)\b|\b\d+\s*(days?|nights?|hours?|hrs?|km|miles?|usd|vnd|baht|people|pax)\b|(giá vé|bao nhiêu|giờ mở cửa|khoảng cách|chi phí|\d+\s*(ngày|đêm|giờ|người|tiếng))/i;
		const questionRx = /\b(how|what|why|when|where|which|who|is it|can you|do i|should|does|are there)\b|(bao nhiêu|khi nào|ở đâu|như thế nào|tại sao|có nên|là gì)|\?/i;

		const geoCounts = {
			ALL: 0,
			verified_cited: 0,
			verified_aio: 0,
			verified_aio_missed: 0,
			conversational: 0,
			ai_opportunity: 0,
			ga4_engaged: 0,
			unverified: 0
		};

		const geoRows = [];
		(cachedQueries || []).forEach((r) => {
			const q = String(r.query || '');
			const qKey = q.trim().toLowerCase();
			const verified = (qKey && cachedGeoVerified && cachedGeoVerified[qKey]) ? cachedGeoVerified[qKey] : null;
			const wordCount = q.trim() ? q.trim().split(/\s+/).length : 0;
			const pos = Number(r.position || 0);
			const prevPos = Number(r.prev_position || 0);
			const clicks = Number(r.clicks || 0);
			const prevClicks = Number(r.prev_clicks || 0);
			const impr = Number(r.impressions || 0);
			const prevImpr = Number(r.prev_impressions || 0);
			const ctr = Number(r.ctr || 0);
			const prevCtr = Number(r.prev_ctr || 0) > 0
				? Number(r.prev_ctr)
				: (prevImpr > 0 ? Number(((prevClicks / prevImpr) * 100).toFixed(2)) : 0);
			const ctrDiff = (r.prev_ctr !== undefined && Number(r.prev_ctr) > 0)
				? Number(r.ctr_diff || 0)
				: Number((ctr - prevCtr).toFixed(2));
			const posDiff = Number(r.position_diff || 0);
			const lp = lpByPath[r.page_path] || null;
			const ga4Sess = lp ? Number(lp.sessions || 0) : 0;
			const ga4Eng = lp ? Number(lp.engagement_rate || 0) : 0;
			const ga4Conv = lp ? Number(lp.conversions || 0) : 0;

			const isCommercialAi = commercialAiRx.test(q) || r.intent === 'commercial';
			const isPlanning = planningRx.test(q);
			const isFactData = factDataRx.test(q);
			const isQuestion = questionRx.test(q);
			const isLongTail = wordCount >= 4;

			const isConversational = isQuestion || isPlanning || isLongTail;
			const isCtrAnomaly = (pos > 0 && pos <= 3 && impr >= 10 && ctr < 5.0)
				|| (pos > 3 && pos <= 10 && impr >= 10 && ctr < 2.2)
				|| (impr >= 20 && ctrDiff < -0.5 && posDiff >= -1.5)
				|| (prevPos > 0 && prevPos <= 10 && pos > prevPos && clicks === 0 && impr >= 10)
				|| (prevPos > 0 && prevPos <= 10 && pos > 10 && ctrDiff < -1.5 && impr >= 10)
				|| (prevImpr > 0 && impr >= 15 && impr >= prevImpr * 1.5 && clicks === 0 && pos > 0 && pos <= 20);
			const isAiOpportunity = (r.intent === 'informational' || r.intent === 'commercial' || isCommercialAi || isFactData) && impr >= 10;
			const isGa4Engaged = ga4Sess >= 5 && (ga4Eng >= 45 || ga4Conv > 0);

			const isVerified = !!verified;
			const isVerifiedCited = !!(verified && (verified.status === 'cited' || verified.status === 'mentioned' || verified.domain_cited || verified.brand_mentioned));
			const isVerifiedAio = !!(verified && (verified.has_ai_overview || verified.status === 'cited' || verified.status === 'mentioned' || verified.status === 'aio_other'));
			const isVerifiedAioMissed = !!(verified && verified.has_ai_overview && !verified.domain_cited && !verified.brand_mentioned);

			if (!isVerified && !isConversational && !isCtrAnomaly && !isAiOpportunity) return;

			const groups = [];
			if (isVerifiedCited) groups.push('verified_cited');
			if (isVerifiedAio) groups.push('verified_aio');
			if (isVerifiedAioMissed) groups.push('verified_aio_missed');
			if (isConversational) groups.push('conversational');
			if (isAiOpportunity) groups.push('ai_opportunity');
			if (isGa4Engaged) groups.push('ga4_engaged');
			if (!isVerified) groups.push('unverified');

			const aiSignals = [];
			if (isCommercialAi) aiSignals.push({ label: 'So sánh & Gợi ý', cls: 'swa-geo-signal-chip--commercial' });
			if (isPlanning) aiSignals.push({ label: 'Lập kế hoạch', cls: 'swa-geo-signal-chip--planning' });
			if (isFactData) aiSignals.push({ label: 'Fact / Data', cls: 'swa-geo-signal-chip--fact' });
			if (isQuestion) aiSignals.push({ label: 'Câu hỏi', cls: 'swa-geo-signal-chip--question' });
			if (isLongTail) aiSignals.push({ label: `Long-tail (${wordCount} từ)`, cls: 'swa-geo-signal-chip--longtail' });

			geoCounts.ALL++;
			groups.forEach((g) => { if (geoCounts[g] !== undefined) geoCounts[g]++; });

			geoRows.push({
				...r,
				wordCount,
				groups,
				aiSignals,
				verified,
				isVerified,
				isVerifiedCited,
				isVerifiedAio,
				isVerifiedAioMissed,
				isConversational,
				isAiOpportunity,
				isGa4Engaged
			});
		});

		cachedGeoRows = geoRows;

		// Render GA4 AI Referral + Live Verification summary strip
		const totalAiSess = (cachedAiReferral || []).reduce((s, r) => s + Number(r.sessions || 0), 0);
		const topAiSrc = (cachedAiReferral || []).slice(0, 4).map((r) => `${escHtml(r.source)}: <strong>${fmtNum(r.sessions)}</strong>`).join(' · ');
		const verifiedTotal = geoCounts.ALL - geoCounts.unverified;
		const $aiSum = $('#swa-geo-ai-ref-summary');
		if ($aiSum.length) {
			const verifySummary = verifiedTotal > 0
				? `Đã xác minh live: <strong>${fmtNum(verifiedTotal)}</strong> từ khóa · <span style="color:#059669;font-weight:700;">${fmtNum(geoCounts.verified_cited)} được trích dẫn/nhắc tên thật</span> · <span style="color:#7c3aed;font-weight:700;">${fmtNum(geoCounts.verified_aio)} có AI Overview thật</span>.`
				: 'Chưa xác minh live từ khóa nào. Bấm <strong>Xác minh AI Overview thật</strong> ở trên để kiểm tra trực tiếp qua Gemini Search Grounding / Perplexity.';
			$aiSum.html(
				(totalAiSess > 0
					? `<strong>AI Referral (GA4):</strong> <span style="color:#059669;font-weight:700;">${fmtNum(totalAiSess)} phiên</span> (${topAiSrc}) &nbsp;|&nbsp; `
					: '<strong>AI Referral (GA4):</strong> Chưa ghi nhận phiên từ ChatGPT/Perplexity/Gemini &nbsp;|&nbsp; ') + verifySummary
			);
		}

		$('#swa-kw-geo-total').text(fmtNum(geoCounts.ALL));
		$('#swa-geo-query-pills .swa-pill').each(function () {
			const b = $(this).data('geobucket');
			$(this).find('.count').text(fmtNum(geoCounts[b] || 0));
		});

		const qFilter = ($('#swa-geo-query-search').val() || '').trim().toLowerCase();
		const filtered = geoRows
			.filter((r) => {
				if (activeGeoKwBucket !== 'ALL' && !r.groups.includes(activeGeoKwBucket)) return false;
				if (activeGeoKwIntent !== 'ALL' && r.intent !== activeGeoKwIntent) return false;
				if (qFilter && !String(r.query || '').toLowerCase().includes(qFilter) && !String(r.page_url || '').toLowerCase().includes(qFilter)) return false;
				return true;
			})
			.sort((a, b) => {
				const aRank = a.isVerifiedCited ? 3 : (a.isVerifiedAio ? 2 : (a.isVerified ? 1 : 0));
				const bRank = b.isVerifiedCited ? 3 : (b.isVerifiedAio ? 2 : (b.isVerified ? 1 : 0));
				if (bRank !== aRank) return bRank - aRank;
				return (Number(b.impressions || 0) - Number(a.impressions || 0)) || (Number(b.clicks || 0) - Number(a.clicks || 0));
			});

		if (!filtered.length) {
			const emptyMsg = activeGeoKwBucket.startsWith('verified_')
				? 'Chưa có từ khóa nào trong nhóm xác minh thật này. Hãy bấm <strong>Xác minh AI Overview thật</strong> ở trên để kiểm tra trực tiếp!'
				: 'Chưa có từ khóa phù hợp nhóm GEO/AI Overview này. Hãy bấm <strong>Đồng bộ ngay</strong> để cập nhật dữ liệu GSC &amp; GA4.';
			$tbody.html(`<tr><td colspan="8">${emptyMsg}</td></tr>`);
			return;
		}

		const rows = filtered.slice(0, 300).map((r, idx) => {
			const pos = Number(r.position || 0);
			const prevPos = Number(r.prev_position || 0);
			const posDiff = Number(r.position_diff || 0);

			let deltaHtml = '<span class="swa-geo-rank-delta is-flat">—</span>';
			if (pos > 0 && prevPos > 0) {
				if (posDiff > 0) {
					deltaHtml = `<span class="swa-geo-rank-delta is-up" title="Tăng ${posDiff} bậc so với kỳ trước">▲ +${posDiff}</span>`;
				} else if (posDiff < 0) {
					deltaHtml = `<span class="swa-geo-rank-delta is-down" title="Giảm ${Math.abs(posDiff)} bậc so với kỳ trước">▼ ${posDiff}</span>`;
				} else {
					deltaHtml = '<span class="swa-geo-rank-delta is-flat">0</span>';
				}
			}

			let badgeHtml = '';
			let statusColHtml = '';

			if (r.verified) {
				const v = r.verified;
				if (v.status === 'cited' || v.domain_cited) {
					badgeHtml = '<span class="swa-geo-ai-badge is-cited" title="Đã xác minh live: Domain của bạn được AI trích dẫn nguồn">✅ GEO Cited</span>';
				} else if (v.status === 'mentioned' || v.brand_mentioned) {
					badgeHtml = '<span class="swa-geo-ai-badge is-mentioned" title="Đã xác minh live: Thương hiệu được nhắc tên trong câu trả lời AI">✅ Brand Mention</span>';
				} else if (v.has_ai_overview || v.status === 'aio_other') {
					badgeHtml = '<span class="swa-geo-ai-badge is-aio" title="Đã xác minh live: Có AI Overview / Grounded Search (đang trích dẫn đối thủ)">⚡ AI Overview thật</span>';
				} else {
					badgeHtml = '<span class="swa-geo-ai-badge is-none" title="Đã xác minh live: AI trả lời không kèm trích dẫn web">⚪ Không AIO</span>';
				}

				const citDomains = (v.citations || [])
					.map((c) => c.domain || '')
					.filter(Boolean)
					.filter((d, i, arr) => arr.indexOf(d) === i)
					.slice(0, 3);
				const citHtml = citDomains.length
					? `<div class="swa-geo-cit-domains">Nguồn AI: ${citDomains.map((d) => `<code>${escHtml(d)}</code>`).join(', ')}</div>`
					: '';
				const metaLine = `<div class="swa-geo-verify-meta">${escHtml(v.engine || 'Gemini')} · ${escHtml(v.checked_at || '')} · <button type="button" class="swa-verify-single-geo-btn is-recheck" data-query="${escHtml(r.query)}" data-url="${escHtml(r.page_url || '')}">Kiểm tra lại</button></div>`;
				statusColHtml = `<div class="swa-geo-signal-list">${r.aiSignals.slice(0, 2).map((s) => `<span class="swa-geo-signal-chip ${s.cls}">${escHtml(s.label)}</span>`).join('')}</div>${citHtml}${metaLine}`;
			} else {
				const signalsHtml = r.aiSignals.map((s) => `<span class="swa-geo-signal-chip ${s.cls}">${escHtml(s.label)}</span>`).join('');
				statusColHtml = `<div class="swa-geo-signal-list">${signalsHtml || '<span class="swa-geo-signal-chip">Ứng viên GEO</span>'}</div>`;
			}

			return `
				<tr>
					<td style="text-align:center;color:var(--swa-color-muted-fg);font-family:var(--swa-font-mono);">${idx + 1}</td>
					<td>
						<div class="swa-geo-kw-head">
							<strong>${escHtml(r.query)}</strong>
							${badgeHtml}
						</div>
						<div class="swa-geo-kw-url">
							<a href="${escHtml(r.page_url)}" target="_blank" rel="noopener noreferrer">${escHtml(r.page_path)}</a>
						</div>
					</td>
					<td>${statusColHtml}</td>
					<td class="is-num">${prevPos > 0 ? prevPos : '—'}</td>
					<td class="is-num"><strong style="color:#0f766e;">${pos > 0 ? pos : '—'}</strong></td>
					<td class="is-num" style="text-align:center;">${deltaHtml}</td>
					<td class="is-num">${fmtNum(r.prev_clicks || 0)} &rarr; <strong>${fmtNum(r.clicks || 0)}</strong></td>
					<td class="is-num">${fmtNum(r.prev_impressions || 0)} &rarr; <strong>${fmtNum(r.impressions || 0)}</strong></td>
				</tr>
			`;
		}).join('');

		$tbody.html(rows);
	};

	const renderOpportunities = (opp) => {
		const lowCtr = opp.low_ctr || [];
		const page2 = opp.page2_wins || [];
		const top10 = opp.top10_wins || [];
		const contentGap = opp.content_gap || [];
		const growth = opp.growth || [];
		const convGap = opp.conv_gap || [];
		const cannibal = opp.cannibal || [];
		const declining = opp.declining || [];

		const intentTag = (intent) => {
			const map = { transactional: 'Đặt/Mua', commercial: 'So sánh', informational: 'Thông tin', navigational: 'Brand' };
			return `<span class="swa-intent-badge swa-intent--${intent}" style="margin-left:4px;">${map[intent] || intent}</span>`;
		};

		const renderCard = (title, desc, badge, itemsHtml) => `
			<div class="swa-opp-card">
				<div class="swa-opp-card__head">
					<h3>${title}</h3>
					<span class="swa-period-badge">${badge}</span>
				</div>
				<p class="swa-opp-card__desc">${desc}</p>
				<div class="swa-opp-list">${itemsHtml || '<div class="swa-opp-row"><span>Chưa phát hiện mục nào trong kỳ này.</span></div>'}</div>
			</div>
		`;

		const renderQueryOpp = (list, statFn) => list.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.query} ${intentTag(r.intent)}</div>
					<div class="swa-opp-row__sub">${r.page_path} · Điểm ưu tiên: <strong>${r.priority_score}</strong></div>
				</div>
				<div class="swa-opp-row__stats">${statFn(r)}</div>
			</div>
		`).join('');

		const lowCtrHtml = lowCtr.map((r) => {
			const extraQ = Array.isArray(r.extra_queries) ? r.extra_queries : [];
			const groupedNote = extraQ.length
				? `<div class="swa-opp-row__sub" style="color:var(--swa-color-muted-fg);">Gom ${1 + extraQ.length} từ khóa cùng URL: ${escHtml(extraQ.slice(0, 3).join(', '))}${extraQ.length > 3 ? ` (+${extraQ.length - 3})` : ''}</div>`
				: '';
			return `
				<div class="swa-opp-row">
					<div class="swa-opp-row__main">
						<div class="swa-opp-row__title">${escHtml(r.query)} ${intentTag(r.intent)}</div>
						<div class="swa-opp-row__sub">${escHtml(r.page_path)} · Điểm ưu tiên: <strong>${r.priority_score}</strong></div>
						${groupedNote}
					</div>
					<div class="swa-opp-row__stats" style="display:flex;align-items:center;gap:8px;">
						<div>CTR ${r.ctr}%<br>${fmtNum(r.impressions)} impr</div>
						${r.page_url ? `<button type="button" class="swa-btn swa-btn--primary swa-ctr-scan-btn" data-url="${escHtml(r.page_url)}" style="height:26px;padding:0 8px;font-size:11px;">Tăng CTR</button>` : ''}
					</div>
				</div>
			`;
		}).join('');
		const page2Html = page2.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${escHtml(r.query)} ${intentTag(r.intent)}</div>
					<div class="swa-opp-row__sub">${escHtml(r.page_path)} · Điểm ưu tiên: <strong>${r.priority_score}</strong></div>
				</div>
				<div class="swa-opp-row__stats" style="display:flex;align-items:center;gap:8px;">
					<div>Pos ${r.position}<br>${fmtNum(r.impressions)} impr</div>
					${r.page_url ? `<button type="button" class="swa-btn swa-btn--primary swa-top10-scan-btn" data-url="${escHtml(r.page_url)}" data-query="${escHtml(r.query)}" style="height:26px;padding:0 8px;font-size:11px;">Quét &amp; Gợi ý</button>` : ''}
				</div>
			</div>
		`).join('');
		const top10Html = top10.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${escHtml(r.query)} ${intentTag(r.intent)}</div>
					<div class="swa-opp-row__sub">${escHtml(r.page_path)} · Điểm ưu tiên: <strong>${r.priority_score}</strong></div>
				</div>
				<div class="swa-opp-row__stats" style="display:flex;align-items:center;gap:8px;">
					<div>Pos ${r.position}<br>${fmtNum(r.clicks)} clicks</div>
					${r.page_url ? `<button type="button" class="swa-btn swa-btn--secondary swa-top10-scan-btn" data-url="${escHtml(r.page_url)}" data-query="${escHtml(r.query)}" style="height:26px;padding:0 8px;font-size:11px;">Quét &amp; Gợi ý</button>` : ''}
				</div>
			</div>
		`).join('');
		const contentGapHtml = renderQueryOpp(contentGap, (r) => `Pos ${r.position}<br>${fmtNum(r.impressions)} impr`);

		const growthHtml = growth.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">Mở rộng Topic Cluster & bài vệ tinh cho trang đang thắng lớn.</div>
				</div>
				<div class="swa-opp-row__stats swa-delta-up">+${r.clicks_delta}% clicks<br>+${r.sessions_delta}% sess</div>
			</div>
		`).join('');

		const convGapHtml = convGap.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">Engagement ${r.engagement_rate}% · Key Events: ${r.key_events}</div>
				</div>
				<div class="swa-opp-row__stats" style="color:#d97706;">${fmtNum(r.sessions)} sess<br>${r.conv_rate || 0}% CR</div>
			</div>
		`).join('');

		const cannibalHtml = cannibal.map((c) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${c.query} <span class="swa-period-badge" style="margin-left:4px;">Điểm ${c.priority_score || 0}</span></div>
					<div class="swa-opp-row__sub">${(c.urls || []).map((u) => `${u.page_url} (Pos ${u.position}, ${u.clicks} clicks)`).join('<br>')}</div>
				</div>
				<div class="swa-opp-row__stats">${(c.urls || []).length} URLs</div>
			</div>
		`).join('');

		const decliningHtml = declining.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">${r.group_reason}</div>
				</div>
				<div class="swa-opp-row__stats swa-delta-down">${r.clicks_delta}% clicks<br>${r.sessions_delta}% sess</div>
			</div>
		`).join('');

		$('#swa-opp-container').html(
			renderCard('1. CTR thấp (Hiển thị cao, CTR thấp)', 'Hiển thị >= 100 nhưng CTR < 2.5% — viết lại Title & Meta Description (ưu tiên theo ý định & tiềm năng).', `${lowCtr.length} cơ hội`, lowCtrHtml) +
			renderCard('2. Từ khóa Trang 2 (Vị trí 11–20)', 'Từ khóa đang đứng trang 2 — bổ sung nội dung chuyên sâu & liên kết nội bộ để đẩy vào Top 10.', `${page2.length} từ khóa`, page2Html) +
			renderCard('3. Cơ hội Top 10 (Vị trí 4–10)', 'Đã ở Trang 1 — tối ưu thêm để bứt phá vào Top 3 (tăng mạnh CTR).', `${top10.length} từ khóa`, top10Html) +
			renderCard('4. Khoảng trống Nội dung (Chưa có trang chuyên biệt)', 'Từ khóa có >= 50 hiển thị nhưng xếp hạng sâu (> 20) hoặc trỏ về trang chủ / — cần bổ sung bài viết riêng.', `${contentGap.length} chủ đề`, contentGapHtml) +
			renderCard('5. Tăng trưởng Lưu lượng (Đang tăng — Nhóm A)', 'URL tăng trưởng liên tục — cơ hội mở rộng Cụm chủ đề và nhân rộng thành công.', `${growth.length} URL`, growthHtml) +
			renderCard('6. Khoảng trống Chuyển đổi (Traffic tốt, chuyển đổi kém — Nhóm D)', 'Có lượt truy cập nhưng Tỷ lệ tương tác < 35% và chưa tạo Chuyển đổi — cần tối ưu CTA & Trang đích.', `${convGap.length} URL`, convGapHtml) +
			renderCard('7. Ăn thịt Từ khóa (Xung đột URL)', 'Nhiều URL cùng xuất hiện cho một từ khóa — điều chỉnh cấu trúc nội dung & liên kết nội bộ.', `${cannibal.length} xung đột`, cannibalHtml) +
			renderCard('8. Trang Suy giảm (Đang giảm — Nhóm C)', 'Lượt nhấp hoặc Phiên tự nhiên giảm >= 15% — phân tích nguyên nhân và phục hồi ngay (P1).', `${declining.length} URL`, decliningHtml)
		);
	};

	const updatePriorityCounts = (counts) => {
		$('#swa-action-priority-pills .swa-pill').each(function () {
			const p = $(this).data('priority');
			$(this).find('.count').text(counts[p] || 0);
		});
	};

	const renderPostFixReport = (rep = {}) => {
		const items = rep.items || [];
		if (!items.length) {
			$('#swa-post-fix-card').hide();
			return;
		}
		$('#swa-post-fix-time').text(
			`Đánh giá lúc: ${rep.evaluated_at || '—'} · Tổng ${rep.total || 0} task đã hoàn thành · Chờ tối thiểu 7 ngày trước khi chấm điểm · Chuẩn đạt: ≥70/100đ (Hạng A/B/C) & có KPI tăng trưởng (cửa sổ 14 ngày)`
		);
		const isObservingItem = (it) => {
			if (it.is_observing !== undefined) return Boolean(it.is_observing);
			if (it.days_since === undefined || it.days_since === null) return false;
			return Number(it.days_since) < Number(it.observation_days || 7);
		};

		const obsCount = rep.observing !== undefined ? Number(rep.observing) : items.filter(isObservingItem).length;
		const monCount = rep.observing !== undefined
			? Number(rep.monitoring || 0)
			: Math.max(0, Number(rep.monitoring || 0) - items.filter((it) => isObservingItem(it) && it.verdict === 'monitoring').length);

		$('#swa-post-fix-badges').html(`
			<span class="swa-pill swa-status-ok"><strong>${rep.improved || 0}</strong> Đạt / Cải thiện</span>
			${obsCount > 0 ? `<span class="swa-pill swa-status-warn"><strong>${obsCount}</strong> Đang chờ dữ liệu</span>` : ''}
			<span class="swa-pill swa-status-warn"><strong>${monCount}</strong> Đang theo dõi</span>
			<span class="swa-pill swa-status-bad"><strong>${rep.declined || 0}</strong> Cần kiểm tra lại</span>
		`);

		const verdictBadge = (it) => {
			if (isObservingItem(it)) return '<span class="swa-pill swa-status-warn">Đang chờ dữ liệu</span>';
			if (it.verdict === 'improved') return '<span class="swa-pill swa-status-ok">Đạt / Cải thiện</span>';
			if (it.verdict === 'declined') return '<span class="swa-pill swa-status-bad">Cần kiểm tra lại</span>';
			return '<span class="swa-pill swa-status-warn">Đang theo dõi</span>';
		};

		const renderChecks = (checks = []) => {
			if (!Array.isArray(checks) || !checks.length) return '';
			return `<div style="margin-top:4px;display:flex;flex-direction:column;gap:2px;">${checks.map((c) => {
				const icon = c.passed === true ? '✓' : (c.passed === false ? '✕' : '•');
				const color = c.passed === true ? '#15803d' : (c.passed === false ? '#dc2626' : '#b45309');
				return `<div style="font-size:11px;color:#334155;"><span style="color:${color};font-weight:700;margin-right:4px;">${icon}</span><strong>${escHtml(c.label || '')}:</strong> ${escHtml(c.detail || '')}</div>`;
			}).join('')}</div>`;
		};

		const renderScoreBadge = (it) => {
			if (isObservingItem(it)) {
				const obsDays = Number(it.observation_days || 7);
				const rem = it.days_remaining !== undefined ? Number(it.days_remaining) : Math.max(1, obsDays - Number(it.days_since || 0));
				return `<div style="font-size:11px;color:var(--swa-color-muted);margin-top:4px;font-family:var(--swa-font-mono);">Chờ dữ liệu (${Number(it.days_since || 0)}/${obsDays} ngày · còn ${rem} ngày)</div>`;
			}
			if (it.score === null || it.score === undefined) {
				return '<div style="font-size:11px;color:var(--swa-color-muted);margin-top:4px;font-family:var(--swa-font-mono);">Điểm: — (Chưa đủ dữ liệu)</div>';
			}
			const g = it.grade || '—';
			const cls = it.score >= 70 ? '#15803d' : (it.score >= 50 ? '#b45309' : '#dc2626');
			return `<div style="font-size:11.5px;margin-top:4px;font-family:var(--swa-font-mono);color:${cls};font-weight:600;">${escHtml(String(it.score))}/100 (Hạng ${escHtml(g)})</div>`;
		};

		const renderActionBtn = (it) => {
			if (isObservingItem(it)) {
				const obsDays = Number(it.observation_days || 7);
				const rem = it.days_remaining !== undefined ? Number(it.days_remaining) : Math.max(1, obsDays - Number(it.days_since || 0));
				return `<span style="color:var(--swa-color-muted);font-size:11px;" title="Cần tối thiểu ${obsDays} ngày dữ liệu GSC/GA4 sau khi sửa trước khi chấm điểm">Đang chờ dữ liệu (còn ${rem} ngày)</span>`;
			}
			if (it.can_close || it.verdict === 'improved') {
				return `<button type="button" class="swa-btn swa-btn--primary swa-postfix-close-btn" data-id="${it.id}" style="height:28px;padding:0 10px;font-size:11.5px;" title="Đánh dấu task đã xác minh đạt chuẩn và đóng khỏi báo cáo">Đóng task</button>`;
			}
			if (it.needs_rework || it.verdict === 'declined') {
				return `<button type="button" class="swa-btn swa-btn--secondary swa-postfix-rescan-btn" data-id="${it.id}" style="height:28px;padding:0 10px;font-size:11.5px;border-color:#dc2626;color:#dc2626;" title="Quét lại HTML/CRO/Keyword Mapping và chuyển task sang trạng thái Cần làm lại">Quét làm lại</button>`;
			}
			const rem14 = it.days_remaining !== undefined ? Number(it.days_remaining) : Math.max(1, 14 - Number(it.days_since || 0));
			return `<span style="color:var(--swa-color-muted);font-size:11px;">Đang theo dõi (còn ${rem14} ngày)</span>`;
		};

		$('#swa-post-fix-tbody').html(items.map((it) => `
			<tr>
				<td><span class="swa-badge swa-badge--${it.priority === 'P1' ? 'C' : (it.priority === 'P2' ? 'D' : 'B')}">${escHtml(it.priority)}</span></td>
				<td>
					<div style="font-weight:600;font-size:12px;">${escHtml(it.title)}</div>
					${it.target_url ? `<div style="font-size:11px;font-family:var(--swa-font-mono);color:var(--swa-color-muted);">${escHtml(it.target_url)}</div>` : ''}
				</td>
				<td>
					<div style="font-size:11.5px;font-family:var(--swa-font-mono);font-weight:600;">${escHtml(it.summary || '')}</div>
					${it.criteria_label ? `<div style="font-size:10.5px;color:var(--swa-color-muted);margin-top:2px;">${escHtml(it.criteria_label)}</div>` : ''}
					${renderChecks(it.criteria_checks)}
				</td>
				<td style="font-size:11.5px;">${escHtml(it.completed_at || '—')}<br><span style="color:var(--swa-color-muted);">(${it.days_since || 0} ngày trước)</span></td>
				<td>
					${verdictBadge(it)}
					${renderScoreBadge(it)}
				</td>
				<td style="text-align:center;white-space:nowrap;">
					${renderActionBtn(it)}
				</td>
			</tr>
		`).join(''));

		$('#swa-post-fix-card').show();
	};

	const isCroAction = (a) => {
		const txt = `${a.title || ''} ${a.solution || ''} ${a.expected_kpi || ''}`.toLowerCase();
		return txt.includes('[cro/sxo]') || txt.includes('chuyển đổi') || txt.includes('bofu') || txt.includes('above the fold') || txt.includes('above-the-fold') || txt.includes('whatsapp');
	};

	const renderActionsTable = () => {
		const filtered = cachedActions.filter((a) => {
			if (activePriority !== 'ALL' && a.priority !== activePriority) return false;
			if (activeActionStatus !== 'ALL' && a.status !== activeActionStatus) return false;
			if (activeActionCroOnly && !isCroAction(a)) return false;
			return true;
		});

		const $tbody = $('#swa-actions-tbody');
		if (!filtered.length) {
			$tbody.html('<tr><td colspan="7">Chưa phát hiện nhiệm vụ SEO nào trong kỳ này.</td></tr>');
			return;
		}

		const rows = filtered.map((a) => {
			const base = a.baseline || {};
			const curr = a.current_snap || {};
			const isQueryTask = base.scope === 'query' || (base.scope !== 'url' && Boolean((a.target_query || '').trim()) && !(a.title || '').includes('[CRO/SXO]') && !(a.title || '').includes('[Internal Link]'));
			const isTodo = a.status === 'todo' || a.status === 'rework';

			const fmtVal = (v, isNum = true) => {
				if (v === undefined || v === null || v === '') return '—';
				return isNum ? fmtNum(v) : String(v);
			};
			const fmtActual = (v, isNum = true) => {
				if (isTodo || v === undefined || v === null || v === '') {
					return '<span style="color:#94a3b8;">Chưa có</span>';
				}
				return `<strong>${isNum ? fmtNum(v) : escHtml(v)}</strong>`;
			};

			const metricRows = [];
			if (isQueryTask) {
				const bPos = base.query_position !== undefined ? base.query_position : base.position;
				const bClk = base.query_clicks !== undefined ? base.query_clicks : base.clicks;
				const targetPos = (a.title || '').includes('Top 3') ? 'Top 3' : 'Top 10';
				metricRows.push(
					{ name: 'Vị trí Từ khóa', b: fmtVal(bPos, false), t: targetPos, act: fmtActual(curr.query_position, false) },
					{ name: 'Lượt nhấp Từ khóa', b: fmtVal(bClk, true), t: 'Tăng trưởng', act: fmtActual(curr.query_clicks, true) },
					{ name: 'Phiên tự nhiên URL', b: fmtVal(base.url_sessions ?? base.sessions, true), t: 'Tăng trưởng', act: fmtActual(curr.url_sessions, true) },
					{ name: 'Chuyển đổi Tự nhiên', b: fmtVal(base.url_key_events, true), t: 'Tăng trưởng', act: fmtActual(curr.url_key_events, true) }
				);
			} else {
				const bClk = base.url_clicks !== undefined ? base.url_clicks : base.clicks;
				const bPos = base.url_position !== undefined ? base.url_position : base.position;
				const bSes = base.url_sessions !== undefined ? base.url_sessions : base.sessions;
				metricRows.push(
					{ name: 'Lượt nhấp URL', b: fmtVal(bClk, true), t: 'Tăng trưởng', act: fmtActual(curr.url_clicks, true) },
					{ name: 'Vị trí TB URL', b: fmtVal(bPos, false), t: 'Cải thiện', act: fmtActual(curr.url_position, false) },
					{ name: 'Phiên tự nhiên URL', b: fmtVal(bSes, true), t: 'Tăng trưởng', act: fmtActual(curr.url_sessions, true) },
					{ name: 'Chuyển đổi Tự nhiên', b: fmtVal(base.url_key_events, true), t: 'Tăng trưởng', act: fmtActual(curr.url_key_events, true) }
				);
			}

			const snapHtml = `
				<table style="width:100%;border-collapse:collapse;font-size:11px;line-height:1.35;">
					<thead>
						<tr style="color:var(--swa-color-muted);border-bottom:1px solid var(--swa-color-border);">
							<th style="text-align:left;padding:2px 4px 2px 0;font-weight:600;">Chỉ số</th>
							<th style="text-align:right;padding:2px 4px;font-weight:600;">Ban đầu</th>
							<th style="text-align:right;padding:2px 4px;font-weight:600;">Mục tiêu</th>
							<th style="text-align:right;padding:2px 0 2px 4px;font-weight:600;">Thực tế</th>
						</tr>
					</thead>
					<tbody>
						${metricRows.map((m) => `
							<tr style="border-bottom:1px dashed #f1f5f9;">
								<td style="padding:2px 4px 2px 0;color:#334155;">${m.name}</td>
								<td style="text-align:right;padding:2px 4px;font-family:var(--swa-font-mono);">${m.b}</td>
								<td style="text-align:right;padding:2px 4px;color:#0f766e;">${m.t}</td>
								<td style="text-align:right;padding:2px 0 2px 4px;font-family:var(--swa-font-mono);">${m.act}</td>
							</tr>
						`).join('')}
					</tbody>
				</table>
			`;

			const causeLabelMap = {
				finding: 'Phát hiện',
				evidence: 'Bằng chứng',
				'root cause': 'Nguyên nhân gốc',
				'next step': 'Bước tiếp theo',
				'phát hiện': 'Phát hiện',
				'bằng chứng': 'Bằng chứng',
				'nguyên nhân gốc': 'Nguyên nhân gốc',
				'bước tiếp theo': 'Bước tiếp theo'
			};
			const formatCauseHtml = (rawCause) => {
				if (!rawCause) return '';
				const lines = String(rawCause).split(/\n+/).map((l) => l.trim()).filter(Boolean);
				if (lines.length >= 2 && /^(Finding|Evidence|Root Cause|Next Step|Phát hiện|Bằng chứng|Nguyên nhân gốc|Bước tiếp theo):/i.test(lines[0])) {
					return `<div style="font-size:11.5px;color:#334155;margin-top:4px;padding:6px 8px;background:#f8fafc;border-left:2px solid #94a3b8;border-radius:4px;">${lines.map((l) => {
						const m = l.match(/^(Finding|Evidence|Root Cause|Next Step|Phát hiện|Bằng chứng|Nguyên nhân gốc|Bước tiếp theo):\s*(.*)$/i);
						if (!m) return `<div>${escHtml(l)}</div>`;
						const viLabel = causeLabelMap[m[1].toLowerCase()] || m[1];
						let valHtml = escHtml(m[2]);
						valHtml = valHtml.replace(/\[Đã xác minh\]/g, '<span class="swa-pill swa-status-ok" style="padding:1px 5px;font-size:10px;">Đã xác minh</span>');
						valHtml = valHtml.replace(/(Chưa xác định nguyên nhân|\[Giả thuyết[^\]]*\])/g, '<span class="swa-pill swa-status-warn" style="padding:1px 5px;font-size:10px;">$1</span>');
						return `<div style="margin-bottom:2px;"><strong>${escHtml(viLabel)}:</strong> ${valHtml}</div>`;
					}).join('')}</div>`;
				}
				return `<div style="font-size:11.5px;color:#475569;margin-top:3px;"><strong>Nguyên nhân:</strong> ${escHtml(rawCause)}</div>`;
			};

			const reworkBadge = a.status === 'rework'
				? '<span class="swa-pill" style="font-size:10px;padding:1px 6px;margin-right:5px;vertical-align:middle;background:#fff7ed;color:#c2410c;border:1px solid #fdba74;font-weight:700;">Cần làm lại</span>'
				: '';
			const croBadge = isCroAction(a)
				? '<span class="swa-pill swa-status-ok" style="font-size:10px;padding:1px 6px;margin-right:5px;vertical-align:middle;">CRO/SXO</span>'
				: '';

			return `
				<tr>
					<td><span class="swa-prio-badge swa-prio--${a.priority}">${a.priority}</span></td>
					<td>
						${reworkBadge}${croBadge}<strong>${a.title}</strong>
						${formatCauseHtml(a.cause)}
						${a.solution ? `<div style="font-size:11.5px;color:#0f172a;margin-top:3px;"><strong>Giải pháp:</strong> ${escHtml(a.solution)}</div>` : ''}
						${a.evidence ? `<div style="font-size:11px;color:#64748b;margin-top:2px;"><strong>Dữ liệu:</strong> ${escHtml(a.evidence)}</div>` : ''}
					</td>
					<td class="swa-url-cell">
						${a.target_url ? `<a href="${a.target_url}" target="_blank" rel="noopener noreferrer">${a.target_url}</a>` : '—'}
						${a.target_query ? `<div class="swa-url-full">Query: <strong>${a.target_query}</strong></div>` : ''}
					</td>
					<td style="font-size:12px;">
						<div>${a.expected_kpi || '—'}</div>
						${a.measurement_method ? `<div style="font-size:11px;color:#64748b;margin-top:3px;"><strong>Đo lường:</strong> ${a.measurement_method}</div>` : ''}
					</td>
					<td>${snapHtml}</td>
					<td>
						<select class="swa-select swa-action-status-select" data-id="${a.id}" style="min-width:130px;height:30px!important;font-size:12px!important;">
							<option value="rework" ${a.status === 'rework' ? 'selected' : ''}>Cần làm lại</option>
							<option value="todo" ${a.status === 'todo' ? 'selected' : ''}>Cần làm</option>
							<option value="in_progress" ${a.status === 'in_progress' ? 'selected' : ''}>Đang triển khai</option>
							<option value="done" ${a.status === 'done' ? 'selected' : ''}>Hoàn thành</option>
							<option value="closed" ${a.status === 'closed' ? 'selected' : ''}>Đã đóng (Verified)</option>
						</select>
					</td>
					<td style="text-align:center;white-space:nowrap;">
						${a.target_url ? `<button type="button" class="swa-btn swa-btn--primary swa-top10-scan-btn" data-url="${escHtml(a.target_url)}" data-query="${escHtml(a.target_query || '')}" data-task-title="${escHtml(a.title || '')}" data-task-cause="${escHtml(a.cause || '')}" style="height:28px;padding:0 8px;font-size:11.5px;margin-right:4px;" title="Quét &amp; Gợi ý xử lý theo nguyên nhân gốc của task">Quét &amp; Gợi ý</button>` : ''}
						<button type="button" class="swa-btn swa-btn--secondary swa-edit-action-btn" data-id="${a.id}" style="height:28px;padding:0 8px;font-size:11.5px;">Sửa</button>
						<button type="button" class="swa-btn swa-btn--secondary swa-delete-action-btn" data-id="${a.id}" style="height:28px;padding:0 8px;font-size:11.5px;color:#dc2626;">Xóa</button>
					</td>
				</tr>
			`;
		}).join('');

		$tbody.html(rows);
	};

	const renderBehaviorTab = (b) => {
		const fastExit = b.fast_exit || [];
		const hiddenGems = b.hidden_gems || [];
		const topConverting = b.top_converting || [];
		const devices = b.devices || [];
		const events = b.events || [];

		const fmtTime = (sec) => {
			const s = Math.round(Number(sec || 0));
			const m = Math.floor(s / 60);
			const rem = s % 60;
			return m > 0 ? `${m}m ${rem}s` : `${rem}s`;
		};

		const renderCard = (title, desc, badge, bodyHtml, fullSpan = false) => `
			<div class="swa-opp-card" ${fullSpan ? 'style="grid-column: 1 / -1;"' : ''}>
				<div class="swa-opp-card__head">
					<h3>${title}</h3>
					<span class="swa-period-badge">${badge}</span>
				</div>
				<p class="swa-opp-card__desc">${desc}</p>
				<div class="swa-opp-list">${bodyHtml || '<div class="swa-opp-row"><span>Chưa có dữ liệu. Hãy bấm Đồng bộ ngay để cập nhật hành vi GA4.</span></div>'}</div>
			</div>
		`;

		// Q6: Devices (Mobile vs Desktop vs Tablet)
		const devicesHtml = devices.length ? `
			<table class="swa-lp-table">
				<thead>
					<tr>
						<th>Thiết bị</th>
						<th class="is-num">Phiên tự nhiên</th>
						<th class="is-num">Tỷ lệ tương tác</th>
						<th class="is-num">Thời gian TB</th>
						<th class="is-num">Chuyển đổi</th>
						<th class="is-num">Tỷ lệ CĐ</th>
					</tr>
				</thead>
				<tbody>
					${devices.map((d) => `
						<tr>
							<td><strong>${d.device}</strong></td>
							<td class="is-num">${fmtNum(d.sessions)}</td>
							<td class="is-num">${d.engagement_rate}%</td>
							<td class="is-num">${fmtTime(d.avg_time)}</td>
							<td class="is-num">${fmtNum(d.key_events)}</td>
							<td class="is-num"><strong>${d.conv_rate}%</strong></td>
						</tr>
					`).join('')}
				</tbody>
			</table>
		` : '';

		// Q4: Events (CTA, WhatsApp, Phone, Form, Booking)
		const { catTotals, mappedEvents } = classifyGa4Events(events);

		// Sort CTA / Key Actions to the top so user sees them first.
		mappedEvents.sort((a, b) => (b.meta.isCta ? 1 : 0) - (a.meta.isCta ? 1 : 0));

		const ctaSummaryHtml = events.length ? `
			<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
				<span class="swa-badge swa-badge--A">WhatsApp: ${fmtNum(catTotals['WhatsApp'])}</span>
				<span class="swa-badge swa-badge--B">Gọi điện: ${fmtNum(catTotals['Gọi điện'])}</span>
				<span class="swa-badge swa-badge--D">Form: ${fmtNum(catTotals['Form'])}</span>
				<span class="swa-badge swa-badge--S">Đặt tour: ${fmtNum(catTotals['Đặt tour'])}</span>
			</div>
		` : '';

		const eventsHtml = ctaSummaryHtml + mappedEvents.map((ev) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">
						${ev.meta.label}
						<span class="swa-badge ${ev.meta.isCta ? 'swa-badge--A' : 'swa-badge--E'}" style="margin-left:6px;">${ev.meta.cat}</span>
					</div>
					<div class="swa-opp-row__sub">Event: <code>${ev.event_name}</code> · ${fmtNum(ev.users)} users</div>
				</div>
				<div class="swa-opp-row__stats">${fmtNum(ev.event_count)} lần${ev.key_events > 0 ? `<br><span class="swa-delta-up">${fmtNum(ev.key_events)} Key Events</span>` : ''}</div>
			</div>
		`).join('');

		// Q1: High traffic, fast exit
		const fastExitHtml = fastExit.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">Bounce ~ ${(100 - r.engagement_rate).toFixed(1)}% · Avg. Time: ${fmtTime(r.avg_time)}</div>
				</div>
				<div class="swa-opp-row__stats swa-delta-down">${fmtNum(r.sessions)} sess<br>Eng: ${r.engagement_rate}%</div>
			</div>
		`).join('');

		// Q2: Low traffic, high engagement (Hidden Gems)
		const hiddenGemsHtml = hiddenGems.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">Avg. Time: ${fmtTime(r.avg_time)} · Pos: ${r.position || '—'}</div>
				</div>
				<div class="swa-opp-row__stats swa-delta-up">${fmtNum(r.sessions)} sess<br>Eng: ${r.engagement_rate}%</div>
			</div>
		`).join('');

		// Q3 & Q5: Top Converting Landing Pages
		const convertingHtml = topConverting.map((r) => `
			<div class="swa-opp-row">
				<div class="swa-opp-row__main">
					<div class="swa-opp-row__title">${r.path || r.url}</div>
					<div class="swa-opp-row__sub">${fmtNum(r.sessions)} sessions · Eng: ${r.engagement_rate}% · Revenue: $${fmtNum(r.revenue)}</div>
				</div>
				<div class="swa-opp-row__stats swa-delta-up">${fmtNum(r.key_events)} Key Events<br>CR: ${r.conv_rate}%</div>
			</div>
		`).join('');

		$('#swa-behavior-container').html(
			renderCard('6. Hành vi theo Thiết bị (Mobile vs Desktop)', 'So sánh chất lượng tương tác và tỷ lệ chuyển đổi giữa các thiết bị từ Organic Search.', `${devices.length} thiết bị`, devicesHtml, true) +
			renderCard('1. Traffic cao nhưng người dùng rời đi nhanh', 'Các trang thu hút >= 10 phiên nhưng Tỷ lệ tương tác < 45% hoặc thời gian đọc < 30s.', `${fastExit.length} trang`, fastExitHtml) +
			renderCard('2. Ít traffic nhưng tương tác tốt (Tiềm năng ẩn)', 'Các trang có < 30 phiên nhưng Tỷ lệ tương tác >= 60% hoặc đọc >= 60s — nên đẩy mạnh SEO.', `${hiddenGems.length} trang`, hiddenGemsHtml) +
			renderCard('3 & 5. Landing Page tạo nhiều chuyển đổi nhất', 'Xếp hạng các trang dẫn người dùng đến đặt tour / tạo Key Events và doanh thu cao nhất.', `${topConverting.length} trang`, convertingHtml) +
			renderCard('4. Sự kiện tương tác GA4 (CTA, WhatsApp, Call, Form)', 'Thống kê các Event phát sinh từ Organic Search (nhấn mạnh các sự kiện CTA / Key Events).', `${events.length} events`, eventsHtml)
		);
	};

	const renderContentTab = (perf, clusters, audit, auditAt) => {
		// 1. Content Performance (5 analytical questions)
		const renderPerfCard = (title, desc, list, statFn) => `
			<div class="swa-opp-card">
				<div class="swa-opp-card__head">
					<h3>${title}</h3>
					<span class="swa-period-badge">${list.length} trang</span>
				</div>
				<p class="swa-opp-card__desc">${desc}</p>
				<div class="swa-opp-list">
					${list.length ? list.map((r) => `
						<div class="swa-opp-row">
							<div class="swa-opp-row__main">
								<div class="swa-opp-row__title">${r.path || r.url}</div>
								<div class="swa-opp-row__sub">${r.top_kw ? `Top Query: '${r.top_kw}' (${r.kw_count} queries)` : `${r.kw_count} queries`}</div>
							</div>
							<div class="swa-opp-row__stats">${statFn(r)}</div>
						</div>
					`).join('') : '<div class="swa-opp-row"><span>Chưa có dữ liệu phù hợp trong kỳ này.</span></div>'}
				</div>
			</div>
		`;

		$('#swa-content-perf-grid').html(
			renderPerfCard('Bài viết mang lại Organic Traffic nhiều nhất', 'Top trang hút người dùng tự nhiên vào website.', perf.top_traffic || [], (r) => `<strong>${fmtNum(r.sessions)}</strong> sess<br>${fmtNum(r.clicks)} clicks`) +
			renderPerfCard('Bài viết đang giảm Clicks / Impressions', 'Các bài có dấu hiệu mất hiển thị hoặc tụt click >= 15%.', perf.declining || [], (r) => `<span class="swa-delta-down">${r.clicks_delta}% clicks<br>${r.impressions_delta}% impr</span>`) +
			renderPerfCard('Nên Cập nhật lại thay vì viết bài mới', 'Impressions >= 100 ở vị trí 5–20 — tối ưu lại bài cũ sẽ lên nhanh hơn.', perf.refresh_candidates || [], (r) => `Pos ${r.position}<br>${fmtNum(r.impressions)} impr`) +
			renderPerfCard('Có traffic nhưng sai lệch Ý định tìm kiếm', 'Phiên tự nhiên >= 10 nhưng Tỷ lệ tương tác < 45% — xem lại nội dung & CTA.', perf.intent_mismatch || [], (r) => `Tương tác: ${r.engagement_rate}%<br>${fmtNum(r.sessions)} phiên`) +
			renderPerfCard('Ứng viên Pillar Page (Trang chủ đề)', 'Bài viết ôm nhiều từ khóa & tổng Impressions lớn nhất để làm trụ cột Cluster.', perf.pillar_candidates || [], (r) => `<strong>${r.kw_count}</strong> queries<br>${fmtNum(r.impressions)} impr`)
		);

		// 2. Content Structure (Topic Clusters)
		const $cBody = $('#swa-clusters-tbody');
		if (!clusters.length) {
			$cBody.html('<tr><td colspan="10">Chưa có dữ liệu cụm chủ đề. Hãy bấm Sync Now để đồng bộ URL.</td></tr>');
		} else {
			const badgeMap = { strong: 'swa-badge--A', medium: 'swa-badge--B', weak: 'swa-badge--D' };
			$cBody.html(clusters.map((c) => `
				<tr>
					<td><strong style="font-family:var(--swa-font-mono);color:var(--swa-color-primary);">${c.cluster}</strong></td>
					<td class="is-num">${fmtNum(c.urls_count)}</td>
					<td class="is-num"><strong>${fmtNum(c.clicks)}</strong></td>
					<td class="is-num">${fmtNum(c.impressions)}</td>
					<td class="is-num">${fmtNum(c.sessions)}</td>
					<td class="is-num"><strong>${fmtNum(c.top10_kw)}</strong> / ${fmtNum(c.total_kw)}</td>
					<td class="is-num">${c.cannibal_count > 0 ? `<span class="swa-cannibal-badge">${c.cannibal_count}</span>` : '0'}</td>
					<td class="is-num">${fmtNum(c.gap_count)}</td>
					<td class="is-num">${c.avg_pos > 0 ? c.avg_pos : '—'}</td>
					<td><span class="swa-badge ${badgeMap[c.strength] || 'swa-badge--E'}">${c.label}</span></td>
				</tr>
			`).join(''));
		}

		// 3. Content Quality (On-page Audit)
		if (auditAt) {
			$('#swa-audit-time').text(`Lần quét On-page gần nhất: ${auditAt}`);
		}

		const renderAuditRows = () => {
			const issuesOnly = $('#swa-audit-issues-only').is(':checked');
			const list = issuesOnly ? audit.filter((a) => (a.issues || []).length > 0) : audit;
			const $aBody = $('#swa-audit-tbody');
			if (!list.length) {
				$aBody.html(`<tr><td colspan="8">${audit.length ? 'Không có URL nào có lỗi.' : 'Chưa có dữ liệu On-page Audit. Bấm "Quét On-page Audit" để kiểm tra cấu trúc nội dung thực tế.'}</td></tr>`);
				return;
			}
			$aBody.html(list.map((a) => {
				const statusCls = a.status >= 200 && a.status < 300 ? 'swa-badge--A' : 'swa-badge--C';
				const wordsCls = a.word_count > 0 && a.word_count < 400 ? 'swa-delta-down' : '';
				const issuesHtml = (a.issues || []).length
					? (a.issues || []).map((iss) => `<span class="swa-badge swa-badge--C" style="margin:2px 4px 2px 0;">${escHtml(iss)}</span>`).join('')
					: '<span class="swa-badge swa-badge--A">Đạt chuẩn</span>';

				const semBadge = a.top_query
					? (a.semantic_match ? '<span class="swa-badge swa-badge--A">Khớp Intent</span>' : '<span class="swa-badge swa-badge--D">Lệch Intent</span>')
					: '<span class="swa-badge swa-badge--E">—</span>';
				const ctaBadge = a.has_cta ? '<span class="swa-badge swa-badge--A">Có CTA</span>' : '<span class="swa-badge swa-badge--C">Thiếu CTA</span>';
				const schemaBadge = a.has_schema ? '<span class="swa-badge swa-badge--A">Schema</span>' : '<span class="swa-badge swa-badge--E">No Schema</span>';
				const eeatBadge = a.has_eeat ? '<span class="swa-badge swa-badge--A">E-E-A-T</span>' : '<span class="swa-badge swa-badge--D">Thiếu E-E-A-T</span>';
				const altInfo = a.imgs_missing_alt > 0 ? `<br><small style="color:#dc2626;">${a.imgs_missing_alt} thiếu alt</small>` : '';

				return `
					<tr>
						<td class="swa-url-cell">
							<a href="${escHtml(a.url)}" target="_blank" rel="noopener noreferrer">${escHtml(a.path || a.url)}</a>
							${a.title ? `<div class="swa-url-full" title="${escHtml(a.title)}">${escHtml(a.title.slice(0, 55))}${a.title.length > 55 ? '...' : ''}</div>` : ''}
							${a.top_query ? `<div class="swa-url-full">Query: <strong>${escHtml(a.top_query)}</strong></div>` : ''}
						</td>
						<td class="is-num"><span class="swa-badge ${statusCls}">${a.status || 'ERR'}</span></td>
						<td class="is-num ${wordsCls}"><strong>${fmtNum(a.word_count)}</strong><br><small>${a.img_count || 0} ảnh</small>${altInfo}</td>
						<td class="is-num">${a.title_len} / ${a.meta_len}</td>
						<td class="is-num">${a.h1_count} / ${a.h2_count || 0} / ${a.h3_count || 0}</td>
						<td class="is-num"><strong>${a.incoming_links || 0}</strong> / ${a.internal_links}</td>
						<td><div style="display:flex;gap:4px;flex-wrap:wrap;">${semBadge}${ctaBadge}${schemaBadge}${eeatBadge}</div></td>
						<td>${issuesHtml}</td>
					</tr>
				`;
			}).join(''));
		};

		if (audit.length) {
			const withIssues = audit.filter((a) => (a.issues || []).length > 0).length;
			const dupTitles = audit.filter((a) => a.duplicate_title).length;
			const dupMetas = audit.filter((a) => a.duplicate_meta).length;
			const avgWords = Math.round(audit.reduce((s, a) => s + Number(a.word_count || 0), 0) / audit.length);
			$('#swa-audit-summary').html(`
				<span class="swa-pill swa-status-ok">${audit.length - withIssues} Đạt chuẩn</span>
				<span class="swa-pill ${withIssues ? 'swa-status-warn' : 'swa-status-ok'}">${withIssues} URL có lỗi</span>
				<span class="swa-pill">TB ${fmtNum(avgWords)} chữ/trang</span>
				${dupTitles ? `<span class="swa-pill swa-status-bad">${dupTitles} Trùng Title</span>` : ''}
				${dupMetas ? `<span class="swa-pill swa-status-warn">${dupMetas} Trùng Meta</span>` : ''}
			`);
		} else {
			$('#swa-audit-summary').empty();
		}

		$('#swa-audit-issues-only').off('change.swaAudit').on('change.swaAudit', renderAuditRows);
		renderAuditRows();
	};

	let cachedTechAudit = {};
	let activeTechRuleFilter = 'all';

	const renderTechnicalTab = (tech, annotations) => {
		cachedTechAudit = tech || {};
		if (tech.audited_at) {
			$('#swa-tech-time').text(`Lần quét Technical SEO gần nhất: ${tech.audited_at}`);
		}

		// Render SEOmator Weighted Audit Report
		const rep = tech.audit_report || null;
		if (rep && rep.categories) {
			$('#swa-export-tech-md-btn').show();
			const sc = Number(rep.score || 0);
			const rawSc = rep.raw_score !== undefined ? Number(rep.raw_score) : sc;
			const gr = rep.grade || 'F';
			const gCls = gr === 'A' || gr === 'B' ? 'swa-status-ok' : (gr === 'C' || gr === 'D' ? 'swa-status-warn' : 'swa-status-bad');
			const cnt = rep.counts || {};
			$('#swa-tech-score-sub').text(`Đánh giá trên ${(tech.urls || []).length} URL (trọng số 7 nhóm chuẩn SEOmator + Core Web Vitals).`);
			$('#swa-tech-score-badges').html(`
				<span class="swa-pill ${gCls}" style="font-size:13px;"><strong>${sc}/100 (Grade ${escHtml(gr)})</strong></span>
				<span class="swa-pill swa-status-ok">${cnt.pass || 0} Pass</span>
				<span class="swa-pill swa-status-warn">${cnt.warn || 0} Warn</span>
				<span class="swa-pill swa-status-bad">${cnt.fail || 0} Fail</span>
				<span class="swa-pill">${cnt['not-measured'] || 0} Chưa đo</span>
			`);

			const caps = rep.score_caps || [];
			if (caps.length) {
				$('#swa-tech-score-caps').html(
					`<strong>Score Cap đang kích hoạt (Điểm gốc ${rawSc} → bị giới hạn ở ${sc}/100):</strong> `
					+ caps.map((cp) => escHtml(cp.reason)).join(' ')
				).show();
			} else {
				$('#swa-tech-score-caps').hide().empty();
			}

			$('#swa-tech-cat-grid').html((rep.categories || []).map((c) => {
				const isUnmeasured = c.score === null || c.score === undefined;
				const cScore = isUnmeasured ? 0 : Number(c.score);
				const cCls = cScore >= 85 ? 'swa-dist-fill--A' : (cScore >= 60 ? 'swa-dist-fill--B' : 'swa-dist-fill--C');
				return `
					<div style="padding:8px 10px;border:1px solid var(--swa-color-border);border-radius:6px;background:var(--swa-color-bg);">
						<div style="display:flex;justify-content:space-between;font-size:12px;font-weight:600;margin-bottom:4px;">
							<span>${escHtml(c.name)} (${c.weight}%)</span>
							<span style="font-family:var(--swa-font-mono);">${isUnmeasured ? 'Chưa đo' : `${cScore}/100`}</span>
						</div>
						<div class="swa-dist-bar"><div class="swa-dist-fill ${cCls}" style="width:${isUnmeasured ? 0 : cScore}%;"></div></div>
						<div style="font-size:11px;color:var(--swa-color-muted);margin-top:4px;">Pass: ${c.pass} · Warn: ${c.warn} · Fail: ${c.fail}${c['not-measured'] ? ` · Chưa đo: ${c['not-measured']}` : ''}</div>
					</div>
				`;
			}).join(''));

			const catNames = { core: 'Core & Crawl', links: 'Links & Redirects', schema: 'Schema & Social', images: 'Images & E-E-A-T', security: 'Security', hygiene: 'GEO & Hygiene', performance: 'CWV Perf' };
			const renderRulesTable = () => {
				const rules = (rep.rules || []).filter((r) => activeTechRuleFilter === 'all' || r.status === activeTechRuleFilter);
				if (!rules.length) {
					$('#swa-tech-rules-tbody').html('<tr><td colspan="5">Không có rule nào ở trạng thái này.</td></tr>');
					return;
				}
				$('#swa-tech-rules-tbody').html(rules.map((r) => {
					const stBadge = r.status === 'pass'
						? '<span class="swa-pill swa-status-ok">PASS</span>'
						: (r.status === 'warn' ? '<span class="swa-pill swa-status-warn">WARN</span>' : (r.status === 'not-measured' ? '<span class="swa-pill">CHƯA ĐO</span>' : '<span class="swa-pill swa-status-bad">FAIL</span>'));
					const urlsTxt = (r.urls || []).length ? r.urls.slice(0, 4).map((u) => `<code>${escHtml(u)}</code>`).join(' ') + (r.urls.length > 4 ? ` (+${r.urls.length - 4})` : '') : '—';
					return `
						<tr>
							<td>${stBadge}</td>
							<td style="font-size:11.5px;">${escHtml(catNames[r.cat] || r.cat)}</td>
							<td><div style="font-weight:600;font-size:12px;">${escHtml(r.title)}</div><div style="font-size:10.5px;color:var(--swa-color-muted);font-family:var(--swa-font-mono);">${escHtml(r.id)} (w:${r.weight || 1})</div></td>
							<td style="font-size:11px;word-break:break-all;">${urlsTxt}</td>
							<td style="font-size:11.5px;color:#334155;">${escHtml(r.fix)}</td>
						</tr>
					`;
				}).join(''));
			};

			$('.swa-tech-filter-btn').off('click.swaTechFilter').on('click.swaTechFilter', function () {
				activeTechRuleFilter = $(this).data('status') || 'all';
				$('.swa-tech-filter-btn').removeClass('is-active');
				$(this).addClass('is-active');
				renderRulesTable();
			});
			renderRulesTable();
			$('#swa-tech-score-card').show();
		} else {
			$('#swa-tech-score-card').hide();
			$('#swa-export-tech-md-btn').hide();
		}

		const robots = tech.robots || {};
		const sitemap = tech.sitemap || {};
		const cwv = tech.cwv || {};
		const llms = tech.llms_txt || {};
		const aiBots = robots.ai_crawlers || {};
		const aiBlocked = Object.entries(aiBots).filter(([, v]) => v === 'blocked').map(([k]) => k);

		const rOk = robots.status === 200 && !(robots.issues || []).length;
		const sOk = sitemap.status === 200 && !(sitemap.issues || []).length;
		const sampledList = sitemap.sampled_urls || [];
		const sampledOk = sampledList.filter((x) => x.status === 200).length;

		const cardsHtml = `
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">robots.txt & AI Bots</span></div>
				<div class="swa-kpi-value" style="font-size:18px;">${robots.status ? `HTTP ${robots.status}` : 'Chưa quét'}</div>
				<div class="swa-kpi-delta">${rOk ? `<span class="swa-delta-up">Hợp lệ</span>` : `<span class="swa-delta-down">${escHtml((robots.issues || ['Chưa kiểm tra']).join(', '))}</span>`}${aiBlocked.length ? ` · <span class="swa-delta-down">Chặn: ${escHtml(aiBlocked.join(', '))}</span>` : (Object.keys(aiBots).length ? ' · AI Bots OK' : '')}</div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Sitemap XML & llms.txt</span></div>
				<div class="swa-kpi-value" style="font-size:18px;">${sitemap.loc_count ? `${fmtNum(sitemap.loc_count)} mục` : (sitemap.status ? `HTTP ${sitemap.status}` : 'Chưa quét')}</div>
				<div class="swa-kpi-delta">${sOk ? `<span class="swa-delta-up">Hợp lệ${sampledList.length ? ` (${sampledOk}/${sampledList.length} mẫu 200)` : ''}</span>` : `<span class="swa-delta-down">${escHtml((sitemap.issues || ['Chưa kiểm tra']).join(', '))}</span>`} · llms.txt: ${llms.exists ? '<span class="swa-delta-up">Có</span>' : '<span class="swa-delta-flat">Chưa có</span>'}</div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Mobile Performance (PSI)</span></div>
				<div class="swa-kpi-value">${cwv.score !== undefined ? `${cwv.score}/100` : '—'}</div>
				<div class="swa-kpi-delta">${cwv.error ? `<span class="swa-delta-down">${cwv.error}</span>` : (cwv.url ? `<span class="swa-delta-flat">LCP: ${cwv.lcp}</span>` : 'Bấm Quét Technical SEO')}</div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Core Web Vitals (INP / CLS)</span></div>
				<div class="swa-kpi-value" style="font-size:18px;">${cwv.inp ? `${cwv.inp} · ${cwv.cls}` : '—'}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">Mục tiêu: LCP &lt;2.5s, INP &lt;200ms, CLS &lt;0.1</span></div>
			</div>
		`;
		$('#swa-tech-overview').html(cardsHtml);

		const urls = tech.urls || [];
		const $tBody = $('#swa-tech-tbody');
		if (!urls.length) {
			$tBody.html('<tr><td colspan="6">Chưa có dữ liệu Technical URL. Bấm "Quét Technical SEO" để kiểm tra.</td></tr>');
		} else {
			$tBody.html(urls.map((u) => {
				const issuesHtml = (u.issues || []).length
					? (u.issues || []).map((iss) => `<span class="swa-badge swa-badge--C" style="margin:2px 4px 2px 0;">${iss}</span>`).join('')
					: '<span class="swa-badge swa-badge--A">Sạch</span>';
				const fixesHtml = (u.fixes || []).length
					? `<div style="font-size:11px;color:#0f172a;margin-top:5px;line-height:1.4;"><strong>Giải pháp:</strong> ${(u.fixes || []).join(' ')}</div>`
					: '';
				const schemasHtml = (u.schemas || []).length
					? (u.schemas || []).map((s) => `<span class="swa-badge swa-badge--B" style="margin:2px 3px 2px 0;">${s}</span>`).join('')
					: '<span class="swa-badge swa-badge--E">Không có</span>';
				const idxBadge = u.gsc_verdict === 'PASS'
					? `<span class="swa-badge swa-badge--A">${u.gsc_index}</span>`
					: `<span class="swa-badge swa-badge--D">${u.gsc_index || '—'}</span>`;

				return `
					<tr>
						<td class="swa-url-cell"><a href="${u.url}" target="_blank" rel="noopener noreferrer">${u.path || u.url}</a></td>
						<td style="font-family:var(--swa-font-mono);font-size:12px;">${u.chain || u.status}</td>
						<td style="font-size:11.5px;">
							<div><strong>Canonical:</strong> ${u.canonical || '<span class="swa-delta-down">Thiếu</span>'}</div>
							<div><strong>Robots:</strong> <code>${u.meta_robots}</code></div>
						</td>
						<td>${schemasHtml}</td>
						<td>${idxBadge}</td>
						<td>${issuesHtml}${fixesHtml}</td>
					</tr>
				`;
			}).join(''));
		}

		const $annList = $('#swa-annotations-list');
		if (!annotations.length) {
			$annList.html('<div class="swa-opp-row"><span>Chưa có mốc thay đổi nào. Hãy thêm ngày deploy/cập nhật để đối chiếu với biến động traffic.</span></div>');
		} else {
			const typeBadge = { Technical: 'swa-badge--B', Content: 'swa-badge--A', 'Google Update': 'swa-badge--D' };
			$annList.html(annotations.map((an) => `
				<div class="swa-opp-row">
					<div class="swa-opp-row__main">
						<div class="swa-opp-row__title">
							<code style="margin-right:6px;">${an.date}</code>
							<span class="swa-badge ${typeBadge[an.type] || 'swa-badge--E'}" style="margin-right:6px;">${an.type}</span>
							${an.title}
						</div>
					</div>
					<div class="swa-opp-row__stats">
						<button type="button" class="swa-btn swa-btn--secondary swa-del-ann-btn" data-id="${an.id}" style="height:24px;padding:0 8px;font-size:11px;color:#dc2626;">Xóa</button>
					</div>
				</div>
			`).join(''));
		}
	};

	const renderGeoTab = (aiRef, geo, prompts = [], vis = {}) => {
		if (geo.audited_at) {
			$('#swa-geo-time').text(`Lần quét GEO Audit gần nhất: ${geo.audited_at}`);
		}

		const totalAiSess = aiRef.reduce((s, r) => s + Number(r.sessions || 0), 0);
		const totalAiConv = aiRef.reduce((s, r) => s + Number(r.key_events || 0), 0);
		const bots = geo.ai_bots || [];
		const allowedBots = bots.filter((b) => b.allowed).length;
		const llms = geo.llms_txt || {};

		$('#swa-geo-kpis').html(`
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Phiên giới thiệu từ AI (GA4)</span></div>
				<div class="swa-kpi-value">${fmtNum(totalAiSess)}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">${aiRef.length} nguồn AI</span></div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">AI Key Events</span></div>
				<div class="swa-kpi-value">${fmtNum(totalAiConv)}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">Chuyển đổi từ AI Search</span></div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">AI Bots Allowed</span></div>
				<div class="swa-kpi-value">${bots.length ? `${allowedBots}/${bots.length}` : '—'}</div>
				<div class="swa-kpi-delta">${bots.length ? (allowedBots === bots.length ? '<span class="swa-delta-up">Mở toàn bộ AI Bot</span>' : '<span class="swa-delta-down">Có bot đang bị chặn</span>') : 'Bấm Quét GEO Audit'}</div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Avg. GEO Score</span></div>
				<div class="swa-kpi-value">${geo.avg_score !== undefined ? `${geo.avg_score}/100` : '—'}</div>
				<div class="swa-kpi-delta">${llms.exists ? '<span class="swa-delta-up">/llms.txt: Có</span>' : '<span class="swa-delta-down">/llms.txt: Chưa có</span>'}</div>
			</div>
		`);

		$('#swa-ai-ref-badge').text(`${aiRef.length} nguồn`);
		$('#swa-ai-ref-list').html(
			aiRef.length
				? aiRef.map((r) => `
					<div class="swa-opp-row">
						<div class="swa-opp-row__main">
							<div class="swa-opp-row__title"><code>${r.source}</code></div>
							<div class="swa-opp-row__sub">Eng. Rate: ${r.engagement_rate}% · Revenue: $${fmtNum(r.revenue)}</div>
						</div>
						<div class="swa-opp-row__stats">${fmtNum(r.sessions)} sess<br>${fmtNum(r.key_events)} events</div>
					</div>
				`).join('')
				: '<div class="swa-opp-row"><span>Chưa ghi nhận traffic từ ChatGPT / Perplexity / Claude / Gemini trong kỳ này (hãy bấm Sync Now để kéo dữ liệu GA4 mới nhất).</span></div>'
		);

		$('#swa-llms-badge').text(llms.exists ? 'llms.txt: OK' : 'llms.txt: Thiếu');
		$('#swa-ai-bots-list').html(
			bots.length
				? bots.map((b) => `
					<div class="swa-opp-row">
						<div class="swa-opp-row__main">
							<div class="swa-opp-row__title"><code>${b.bot}</code></div>
							<div class="swa-opp-row__sub">${b.desc} (${b.source})</div>
						</div>
						<div class="swa-opp-row__stats">${b.allowed ? '<span class="swa-badge swa-badge--A">Cho phép</span>' : '<span class="swa-badge swa-badge--C">Đang chặn</span>'}</div>
					</div>
				`).join('')
				: '<div class="swa-opp-row"><span>Bấm "Quét GEO Audit" để kiểm tra robots.txt & /llms.txt.</span></div>'
		);

		const urls = geo.urls || [];
		const $gBody = $('#swa-geo-tbody');
		if (!urls.length) {
			$gBody.html('<tr><td colspan="8">Chưa có dữ liệu GEO Audit. Bấm "Quét GEO Audit" để chấm điểm tối ưu AI Search.</td></tr>');
		} else {
			const yn = (ok) => ok ? '<span class="swa-badge swa-badge--A">Đạt</span>' : '<span class="swa-badge swa-badge--E">Thiếu</span>';
			$gBody.html(urls.map((u) => {
				const sCls = u.geo_score >= 80 ? 'swa-badge--A' : (u.geo_score >= 50 ? 'swa-badge--D' : 'swa-badge--C');
				const fixText = (u.fixes || []).length ? (u.fixes || []).join(' ') : '<span class="swa-badge swa-badge--A">Chuẩn GEO</span>';
				return `
					<tr>
						<td class="swa-url-cell"><a href="${u.url}" target="_blank" rel="noopener noreferrer">${u.path || u.url}</a></td>
						<td class="is-num"><span class="swa-badge ${sCls}">${u.geo_score}/100</span></td>
						<td>${yn(u.has_lists || u.has_table)}</td>
						<td>${yn(u.has_faq)}</td>
						<td>${yn(u.has_facts)}</td>
						<td>${yn(u.has_entity)}</td>
						<td style="font-size:11.5px;line-height:1.45;">${fixText}</td>
						<td style="text-align:center;">
							<button type="button" class="swa-btn swa-btn--primary swa-geo-opt-btn" data-url="${u.url}" style="height:28px;padding:0 10px;font-size:11.5px;">Tối ưu AI</button>
						</td>
					</tr>
				`;
			}).join(''));
		}

		// GEO Phase 2: Prompt Visibility & Citations
		if (prompts.length && !$('#swa-geo-prompts').val()) {
			$('#swa-geo-prompts').val(prompts.join('\n'));
		}
		if (vis.checked_at) {
			$('#swa-geo-vis-time').text(`Lần kiểm tra AI Visibility gần nhất: ${vis.checked_at}`);
		}

		const topDom = vis.top_domains || [];
		const topComp = topDom.find((d) => !d.is_us);
		$('#swa-geo-vis-kpis').html(`
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Brand Mention Rate</span></div>
				<div class="swa-kpi-value">${vis.mention_rate !== undefined ? `${vis.mention_rate}%` : '—'}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">AI nhắc tên thương hiệu</span></div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Domain Citation Rate</span></div>
				<div class="swa-kpi-value">${vis.cited_rate !== undefined ? `${vis.cited_rate}%` : '—'}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">AI trích dẫn link web của bạn</span></div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Prompts Đã Kiểm Tra</span></div>
				<div class="swa-kpi-value">${fmtNum(vis.total || 0)}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">Gemini Grounding / Perplexity</span></div>
			</div>
			<div class="swa-kpi-card">
				<div class="swa-kpi-top"><span class="swa-kpi-title">Top Nguồn Trích Dẫn</span></div>
				<div class="swa-kpi-value" style="font-size:15px;word-break:break-all;">${topComp ? topComp.domain : '—'}</div>
				<div class="swa-kpi-delta"><span class="swa-delta-flat">${topComp ? `${topComp.count} lần được AI trích dẫn` : 'Chưa có dữ liệu'}</span></div>
			</div>
		`);

		const vRows = vis.results || [];
		const $vBody = $('#swa-geo-vis-tbody');
		if (!vRows.length) {
			$vBody.html('<tr><td colspan="6">Nhập Prompt mục tiêu và bấm "Kiểm tra AI Visibility" để đo lường.</td></tr>');
		} else {
			$vBody.html(vRows.map((r) => {
				const cits = (r.citations || []).map((c) => `<a href="${c.url}" target="_blank" rel="noopener noreferrer" style="display:inline-block;margin:1px 4px 1px 0;font-size:11px;">${c.domain || c.url}</a>`).join('') || '—';
				return `
					<tr>
						<td><strong>${r.prompt}</strong></td>
						<td style="font-size:11.5px;">${r.engine || '—'}</td>
						<td>${r.brand_mentioned ? '<span class="swa-badge swa-badge--A">Có nhắc</span>' : '<span class="swa-badge swa-badge--E">Không</span>'}</td>
						<td>${r.domain_cited ? '<span class="swa-badge swa-badge--A">Có trích dẫn</span>' : '<span class="swa-badge swa-badge--C">Chưa</span>'}</td>
						<td>${cits}</td>
						<td style="font-size:11.5px;color:#475569;">${r.error ? `<span class="swa-delta-down">${r.error}</span>` : (r.excerpt || '—')}</td>
					</tr>
				`;
			}).join(''));
		}

		$('#swa-geo-domains-list').html(
			topDom.length
				? topDom.map((d) => `
					<div class="swa-opp-row">
						<div class="swa-opp-row__main">
							<div class="swa-opp-row__title">
								<code>${d.domain}</code>
								${d.is_us ? '<span class="swa-badge swa-badge--A" style="margin-left:6px;">Website của bạn</span>' : '<span class="swa-badge swa-badge--E" style="margin-left:6px;">Đối thủ / Nguồn ngoài</span>'}
							</div>
						</div>
						<div class="swa-opp-row__stats">${fmtNum(d.count)} lần trích dẫn</div>
					</div>
				`).join('')
				: '<div class="swa-opp-row"><span>Chưa có dữ liệu bảng xếp hạng trích dẫn.</span></div>'
		);
	};

	const openActionModal = (prefill = {}) => {
		$('#swa-act-id').val(prefill.id || 0);
		$('#swa-act-title').val(prefill.title || '');
		$('#swa-act-priority').val(prefill.priority || 'P2');
		$('#swa-act-status').val(prefill.status || 'todo');
		$('#swa-act-url').val(prefill.target_url || '');
		$('#swa-act-query').val(prefill.target_query || '');
		$('#swa-act-evidence').val(prefill.evidence || '');
		$('#swa-act-cause').val(prefill.cause || '');
		$('#swa-act-solution').val(prefill.solution || '');
		$('#swa-act-kpi').val(prefill.expected_kpi || '');
		$('#swa-act-measure').val(prefill.measurement_method || '');
		$('#swa-act-baseline').val(prefill.baseline_json || '');
		$('#swa-action-modal').fadeIn(150);
	};

	// Tabs
	$(document).on('click', '.swa-tab', function () {
		const tab = $(this).data('tab');
		$('.swa-tab').removeClass('is-active').attr('aria-selected', 'false');
		$(this).addClass('is-active').attr('aria-selected', 'true');
		$('.swa-tab-panel').removeClass('is-active');
		$(`#swa-tab-${tab}`).addClass('is-active');
	});

	// Filters
	$('#swa-site-filter, #swa-range-filter').on('change', loadDashboard);
	$('#swa-url-search').on('input', renderLandingPagesTable);

	$(document).on('click', '#swa-group-pills .swa-pill', function () {
		$('#swa-group-pills .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		activeGroup = $(this).data('group');
		activeUrlHealthFilter = 'ALL';
		$('#swa-url-health-filter-badge').hide();
		renderUrlHealthKPIs(cachedLandingPages);
		renderLandingPagesTable();
	});

	$(document).on('click', '.swa-url-health-card', function () {
		const key = $(this).data('url-health') || 'ALL';
		activeUrlHealthFilter = (activeUrlHealthFilter === key) ? 'ALL' : key;
		activeGroup = 'ALL';
		$('#swa-group-pills .swa-pill').removeClass('is-active').first().addClass('is-active');

		const labels = {
			top10: 'Đang lọc: URL Top 10 (Bấm để bỏ)',
			out_top10: 'Đang lọc: URL vừa Out Top 10 (Bấm để bỏ)',
			growing: 'Đang lọc: URL đang tăng Clicks (Bấm để bỏ)',
			declining: 'Đang lọc: URL đang giảm Clicks (Bấm để bỏ)'
		};
		if (activeUrlHealthFilter === 'ALL') {
			$('#swa-url-health-filter-badge').hide();
		} else {
			$('#swa-url-health-filter-badge').text(labels[activeUrlHealthFilter] || 'Đang lọc (Bấm để bỏ)').show();
			document.getElementById('swa-lp-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}
		renderUrlHealthKPIs(cachedLandingPages);
		renderLandingPagesTable();
	});

	$(document).on('click', '#swa-url-health-filter-badge', function () {
		activeUrlHealthFilter = 'ALL';
		$(this).hide();
		renderUrlHealthKPIs(cachedLandingPages);
		renderLandingPagesTable();
	});

	// Query filters & Jump from Landing Page
	$(document).on('click', '#swa-query-bucket-pills .swa-pill', function () {
		$('#swa-query-bucket-pills .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		activeBucket = $(this).data('bucket');
		renderQueriesTable();
	});

	$('#swa-intent-filter').on('change', function () {
		activeIntent = $(this).val() || 'ALL';
		renderQueriesTable();
	});

	$('#swa-query-search').on('input', renderQueriesTable);

	// Sub-tabs inside Tab 02 (SEO vs GEO) & GEO Query filters
	$(document).on('click', '#swa-kw-subtabs .swa-pill', function () {
		const sub = $(this).data('kwtab') || 'seo';
		$('#swa-kw-subtabs .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		$('.swa-kw-subpane').hide();
		$(`#swa-kw-pane-${sub}`).show();
		if (sub === 'geo') {
			renderGeoQueriesTable();
		}
	});

	$(document).on('click', '#swa-geo-query-pills .swa-pill', function () {
		$('#swa-geo-query-pills .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		activeGeoKwBucket = $(this).data('geobucket') || 'ALL';
		renderGeoQueriesTable();
	});

	$('#swa-geo-intent-filter').on('change', function () {
		activeGeoKwIntent = $(this).val() || 'ALL';
		renderGeoQueriesTable();
	});

	$('#swa-geo-query-search').on('input', renderGeoQueriesTable);

	// Live-verify GEO / AI Overview keywords in batches
	const runGeoKeywordVerification = (itemsToVerify, onComplete) => {
		const siteId = $('#swa-site-filter').val() || 0;
		const chunkSize = 2;
		const chunks = [];
		for (let i = 0; i < itemsToVerify.length; i += chunkSize) {
			chunks.push(itemsToVerify.slice(i, i + chunkSize));
		}

		let doneCount = 0;
		let errCount = 0;
		let lastError = '';
		const total = itemsToVerify.length;
		const $prog = $('#swa-geo-verify-progress');
		$prog.text(`Đang xác minh 0/${total} từ khóa qua Gemini Search Grounding / Perplexity...`).show();

		const nextChunk = (idx) => {
			if (idx >= chunks.length) {
				if (errCount > 0) {
					$prog.text(`Hoàn tất ${doneCount}/${total} từ khóa (${errCount} lỗi${lastError ? ': ' + lastError : ''}).`);
					if (lastError) {
						showNotice(`Lỗi xác minh GEO: ${lastError}`, 'error');
					}
				} else {
					$prog.text(`Hoàn tất xác minh ${doneCount}/${total} từ khóa.`);
					setTimeout(() => $prog.fadeOut(300), 3000);
				}
				if (typeof onComplete === 'function') onComplete();
				return;
			}

			$.ajax({
				url: swaAdmin.ajaxUrl,
				method: 'POST',
				timeout: 90000,
				data: {
					action: 'swa_verify_geo_keywords',
					nonce: swaAdmin.nonce,
					site_id: siteId,
					keywords: JSON.stringify(chunks[idx])
				}
			}).done((res) => {
				if (!res.success) {
					showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
					$prog.hide();
					if (typeof onComplete === 'function') onComplete();
					return;
				}
				const data = res.data || {};
				if (data.verified_map) {
					cachedGeoVerified = { ...cachedGeoVerified, ...data.verified_map };
				}
				const chunkResults = data.results || [];
				let chunkErrors = 0;
				chunkResults.forEach((r) => {
					if (r.error) {
						errCount++;
						chunkErrors++;
						lastError = r.error;
					}
				});
				doneCount += chunks[idx].length;
				$prog.text(`Đang xác minh ${doneCount}/${total} từ khóa qua Gemini Search Grounding / Perplexity...`);
				renderGeoQueriesTable();

				if (data.quota_exceeded || (chunkResults.length > 0 && chunkErrors === chunkResults.length)) {
					const errText = data.quota_error || lastError || swaAdmin.i18n.errorGeneric;
					const isQuotaErr = Boolean(data.quota_exceeded) || /quota|rate[\s-]?limit|429|exceeded|limit:\s*0/i.test(errText);
					const quotaHint = isQuotaErr ? ' (Lưu ý: Google Search Grounding bị tắt trên gói Free Tier (limit: 0). Vui lòng bật Billing trên Google AI Studio để nhận 5.000 lượt grounded search miễn phí/tháng, hoặc nhập thêm Perplexity API Key trong Settings để hệ thống tự chuyển dự phòng).' : '';
					$prog.text(`Dừng xác minh do lỗi API: ${errText}${quotaHint}`);
					showNotice(`Lỗi xác minh GEO: ${errText}${quotaHint}`, 'error');
					if (typeof onComplete === 'function') onComplete();
					return;
				}

				nextChunk(idx + 1);
			}).fail((jqXHR, textStatus, errorThrown) => {
				const serverMsg = jqXHR.responseJSON?.data?.message;
				const httpInfo = textStatus === 'timeout'
					? 'Hết thời gian chờ phản hồi (Timeout)'
					: (jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus);
				const msg = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
				showNotice(msg, 'error');
				$prog.hide();
				if (typeof onComplete === 'function') onComplete();
			});
		};

		nextChunk(0);
	};

	$(document).on('click', '#swa-verify-geo-kw-btn', function () {
		const $btn = $(this);
		const limit = Number($('#swa-geo-verify-limit').val() || 10);
		const qFilter = ($('#swa-geo-query-search').val() || '').trim().toLowerCase();

		const candidates = (cachedGeoRows || [])
			.filter((r) => {
				if (r.isVerified) return false;
				if (activeGeoKwBucket !== 'ALL' && !activeGeoKwBucket.startsWith('verified_') && activeGeoKwBucket !== 'unverified') {
					if (!r.groups.includes(activeGeoKwBucket)) return false;
				}
				if (activeGeoKwIntent !== 'ALL' && r.intent !== activeGeoKwIntent) return false;
				if (qFilter && !String(r.query || '').toLowerCase().includes(qFilter) && !String(r.page_url || '').toLowerCase().includes(qFilter)) return false;
				return true;
			})
			.sort((a, b) => Number(b.impressions || 0) - Number(a.impressions || 0))
			.slice(0, limit)
			.map((r) => ({ query: r.query, page_url: r.page_url || '' }));

		if (!candidates.length) {
			showNotice('Tất cả từ khóa phù hợp đã được xác minh hoặc chưa có dữ liệu từ khóa.', 'warning');
			return;
		}

		$btn.prop('disabled', true).find('span').text('Đang xác minh...');
		runGeoKeywordVerification(candidates, () => {
			$btn.prop('disabled', false).find('span').text('Xác minh AI Overview thật');
		});
	});

	$(document).on('click', '.swa-verify-single-geo-btn', function () {
		const $btn = $(this);
		const origText = $btn.text();
		const query = String($btn.data('query') || '');
		const url = String($btn.data('url') || '');
		if (!query) return;
		$btn.prop('disabled', true).text('Đang kiểm tra...');
		runGeoKeywordVerification([{ query, page_url: url }], () => {
			if (document.body.contains($btn[0])) {
				$btn.prop('disabled', false).text(origText);
			}
		});
	});

	$(document).on('click', '.swa-jump-queries-btn', function () {
		const path = $(this).data('path') || '';
		$('#swa-query-search').val(path);
		$('.swa-tab[data-tab="queries"]').trigger('click');
		renderQueriesTable();
	});

	// Sync Now
	$('#swa-sync-btn').on('click', function () {
		const $btn = $(this);
		if ($btn.hasClass('is-loading')) return;

		$btn.addClass('is-loading').prop('disabled', true);
		showNotice(swaAdmin.i18n.syncing, 'warning');

		$.ajax({
			url: swaAdmin.ajaxUrl,
			method: 'POST',
			timeout: 300000,
			data: {
				action: 'swa_sync_data',
				nonce: swaAdmin.nonce,
				site_id: $('#swa-site-filter').val() || 0,
				days: $('#swa-range-filter').val() || 28
			}
		}).done((res) => {
			if (res && res.success) {
				const warns = res.data.warnings && res.data.warnings.length
					? `<br><small>Lưu ý: ${res.data.warnings.join(' | ')}</small>`
					: '';
				const pf = res.data.post_fix_report || {};
				const pfObsPart = Number(pf.observing || 0) > 0 ? `${pf.observing} Đang chờ dữ liệu · ` : '';
				const pfText = Number(pf.total || 0) > 0
					? `<br><small><strong>Báo cáo ${pf.total} Task đã Fix:</strong> ${pf.improved || 0} Đạt/Cải thiện · ${pfObsPart}${pf.monitoring || 0} Đang theo dõi · ${pf.declined || 0} Cần kiểm tra lại (xem chi tiết tại Tab 04).</small>`
					: '';
				showNotice(`${swaAdmin.i18n.syncDone} (${res.data.synced_rows || 0} bản ghi ngày)${pfText}${warns}`, warns ? 'warning' : 'success');
				loadDashboard();
			} else {
				showNotice(res?.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = textStatus === 'timeout'
				? 'Hết thời gian chờ phản hồi (Timeout)'
				: (jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus);
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.removeClass('is-loading').prop('disabled', false);
		});
	});

	// Test Connection (Settings Page)
	$('#swa-test-conn-btn').on('click', function () {
		const $res = $('#swa-test-conn-result');
		$res.text(swaAdmin.i18n.testing).css('color', '#475569');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_test_connection',
			nonce: swaAdmin.nonce
		}).done((res) => {
			if (res.success) {
				$res.text(res.data.message).css('color', '#059669');
			} else {
				$res.text(res.data?.message || swaAdmin.i18n.errorGeneric).css('color', '#DC2626');
			}
		}).fail(() => {
			$res.text(swaAdmin.i18n.errorGeneric).css('color', '#DC2626');
		});
	});

	// Test Gemini API Key & Google Search Grounding (Settings Page)
	$('#swa-test-gemini-btn').on('click', function () {
		const $btn = $(this);
		const $res = $('#swa-test-gemini-result');
		$btn.prop('disabled', true);
		$res.text(swaAdmin.i18n.testing || 'Đang kiểm tra Gemini & Grounding...').css('color', '#475569');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_test_gemini_connection',
			nonce: swaAdmin.nonce,
			api_key: ($('#swa_gemini_api_key').val() || '').trim()
		}).done((res) => {
			if (res && res.success) {
				$res.text(res.data?.message || 'OK').css('color', '#059669');
			} else {
				const diag = res?.data?.diagnostic;
				const color = diag?.standard?.ok ? '#D97706' : '#DC2626';
				$res.text(res?.data?.message || swaAdmin.i18n.errorGeneric).css('color', color);
			}
		}).fail(() => {
			$res.text(swaAdmin.i18n.errorGeneric).css('color', '#DC2626');
		}).always(() => {
			$btn.prop('disabled', false);
		});
	});

	// URL Trend Modal
	$(document).on('click', '.swa-view-trend-btn', function () {
		const linkId = $(this).data('id');
		const url = $(this).data('url');
		const days = $('#swa-range-filter').val() || 28;

		$('#swa-modal-title').text(url);
		$('#swa-url-modal').fadeIn(150);

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_get_url_trend',
			nonce: swaAdmin.nonce,
			link_id: linkId,
			days: days
		}).done((res) => {
			if (!res.success) return;
			const trend = res.data.trend || [];
			const ctx = document.getElementById('swa-url-trend-chart');
			if (urlTrendChart) urlTrendChart.destroy();

			urlTrendChart = new Chart(ctx, {
				type: 'line',
				data: {
					labels: trend.map((r) => r.metric_date),
					datasets: [
						{ label: 'Lượt nhấp GSC', data: trend.map((r) => Number(r.clicks)), borderColor: '#1E40AF', borderWidth: 2, tension: 0.3 },
						{ label: 'Phiên tự nhiên GA4', data: trend.map((r) => Number(r.sessions)), borderColor: '#059669', borderWidth: 2, tension: 0.3 }
					]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					scales: {
						x: { ticks: { font: { family: "'Fira Code', monospace", size: 11 } }, grid: { display: false } },
						y: { beginAtZero: true, ticks: { font: { family: "'Fira Code', monospace", size: 11 } } }
					}
				}
			});
		});
	});

	const closeModal = () => {
		$('.swa-modal').fadeOut(150);
	};

	$(document).on('click', '.swa-modal__close, .swa-modal__backdrop', closeModal);
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('.swa-modal:visible').length) {
			closeModal();
		}
	});

	// Action Plan Events
	$(document).on('click', '#swa-action-priority-pills .swa-pill', function () {
		$('#swa-action-priority-pills .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		activePriority = $(this).data('priority');
		renderActionsTable();
	});

	$('#swa-action-status-filter').on('change', function () {
		activeActionStatus = $(this).val() || 'ALL';
		renderActionsTable();
	});

	$('#swa-action-cro-filter').on('click', function () {
		activeActionCroOnly = !activeActionCroOnly;
		$(this).toggleClass('is-active', activeActionCroOnly).attr('data-cro-only', activeActionCroOnly ? '1' : '0');
		renderActionsTable();
	});

	$('#swa-run-audit-btn').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang quét URL...');
		showNotice('Đang quét cấu trúc HTML (Title, H1, Word Count, Internal Links, Schema)...', 'warning');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_run_content_audit',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0
		}).done((res) => {
			if (res.success) {
				showNotice(res.data.message, 'success');
				loadDashboard();
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Quét On-page Audit');
		});
	});

	$('#swa-run-tech-btn').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang quét Technical...');
		showNotice('Đang kiểm tra robots.txt, Sitemap, Core Web Vitals, Redirects, Schema & GSC Indexing...', 'warning');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_run_technical_audit',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0
		}).done((res) => {
			if (res.success) {
				showNotice(res.data.message, 'success');
				loadDashboard();
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Quét Technical SEO');
		});
	});

	$('#swa-annotation-form').on('submit', function (e) {
		e.preventDefault();
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_save_annotation',
			nonce: swaAdmin.nonce,
			date: $('#swa-ann-date').val(),
			type: $('#swa-ann-type').val(),
			title: $('#swa-ann-title').val()
		}).done((res) => {
			if (res.success) {
				$('#swa-ann-title').val('');
				showNotice('Đã lưu mốc thay đổi vào nhật ký.', 'success');
				loadDashboard();
			}
		});
	});

	$(document).on('click', '.swa-del-ann-btn', function () {
		const id = $(this).data('id');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_delete_annotation',
			nonce: swaAdmin.nonce,
			id
		}).done((res) => {
			if (res.success) loadDashboard();
		});
	});

	$('#swa-run-geo-btn').on('click', function () {
		const $btn = $(this);
		const siteId = $('#swa-site-filter').val() || 0;
		$btn.prop('disabled', true).find('span').text('Đang quét GEO...');
		$('#swa-geo-progress').slideDown(150);
		$('#swa-geo-progress-text').text('Đang khởi tạo quét AI Bots, /llms.txt & lô URL đầu tiên...');
		$('#swa-geo-progress-pct').text('0%');
		$('#swa-geo-progress-fill').css('width', '0%');

		const runBatch = (offset) => {
			$.post(swaAdmin.ajaxUrl, {
				action: 'swa_run_geo_audit',
				nonce: swaAdmin.nonce,
				site_id: siteId,
				offset: offset
			}).done((res) => {
				if (!res.success) {
					showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
					$btn.prop('disabled', false).find('span').text('Quét GEO Audit (Toàn bộ URL)');
					return;
				}
				const d = res.data;
				const pct = d.total > 0 ? Math.round((d.processed / d.total) * 100) : 100;
				$('#swa-geo-progress-text').text(`Đã quét ${d.processed} / ${d.total} URL...`);
				$('#swa-geo-progress-pct').text(`${pct}%`);
				$('#swa-geo-progress-fill').css('width', `${pct}%`);

				if (!d.done) {
					runBatch(d.processed);
				} else {
					showNotice(d.message, 'success');
					$btn.prop('disabled', false).find('span').text('Quét GEO Audit (Toàn bộ URL)');
					setTimeout(() => $('#swa-geo-progress').slideUp(200), 1200);
					loadDashboard();
				}
			}).fail(() => {
				showNotice(swaAdmin.i18n.errorGeneric, 'error');
				$btn.prop('disabled', false).find('span').text('Quét GEO Audit (Toàn bộ URL)');
			});
		};

		runBatch(0);
	});

	$('#swa-run-geo-vis-btn').on('click', function () {
		const $btn = $(this);
		const prompts = $('#swa-geo-prompts').val() || '';
		$btn.prop('disabled', true).find('span').text('Đang hỏi AI...');
		showNotice('Đang gửi bộ Prompt qua Gemini Search Grounding / Perplexity để kiểm tra Brand Mention & Citations...', 'warning');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_run_geo_visibility',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			prompts: prompts
		}).done((res) => {
			if (res.success) {
				showNotice(res.data.message, 'success');
				loadDashboard();
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Kiểm tra AI Visibility');
		});
	});

	$('#swa-gen-llms-btn').on('click', function () {
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_generate_llms_txt',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0
		}).done((res) => {
			if (res.success) {
				$('#swa-llms-preview').val(res.data.content);
				$('#swa-llms-box').slideDown(150);
			}
		});
	});

	$('#swa-copy-llms-btn').on('click', function () {
		const el = document.getElementById('swa-llms-preview');
		if (!el) return;
		el.select();
		navigator.clipboard?.writeText(el.value);
		showNotice('Đã copy nội dung mẫu /llms.txt vào clipboard!', 'success');
	});

	// GEO Phase 4: AI Crawlability, Bot Telemetry & Technical Readiness
	let cachedPhase4Audit = {};
	let cachedPhase4Report = {};
	let currentP4LogFilter = 'all';

	const renderPhase4LogsTable = () => {
		const urlRows = cachedPhase4Report.url_rows || [];
		const errRows = cachedPhase4Report.errors || [];
		const $tbody = $('#swa-geo-p4-logs-tbody');
		let rows = [];

		if (currentP4LogFilter === 'errors') {
			rows = errRows.map((r) => ({
				bot_name: r.bot_name,
				bot_group: r.bot_group,
				url_path: r.url_path,
				latest_status: r.http_status,
				crawl_count: 1,
				last_crawled_at: r.crawled_at,
				source: r.source
			}));
		} else if (currentP4LogFilter === 'ai_search') {
			rows = urlRows.filter((r) => r.bot_group === 'ai_search');
		} else {
			rows = urlRows;
		}

		if (!rows.length) {
			$tbody.html('<tr><td colspan="5">Chưa có dữ liệu bot log phù hợp bộ lọc.</td></tr>');
			return;
		}

		$tbody.html(rows.map((r) => {
			const st = Number(r.latest_status || 0);
			const stCls = st >= 200 && st < 300 ? 'swa-status-ok' : (st >= 300 && st < 400 ? 'swa-status-warn' : 'swa-status-bad');
			const grpTag = r.bot_group === 'ai_search' ? 'AI Search' : (r.bot_group === 'ai_training' ? 'Training' : 'Search');
			return `<tr>
				<td><strong>${escHtml(r.bot_name)}</strong><br><span style="font-size:11px;color:var(--swa-color-muted);">${grpTag}</span></td>
				<td style="word-break:break-all;font-family:var(--swa-font-mono);font-size:11.5px;">${escHtml(r.url_path)}</td>
				<td class="is-num"><span class="swa-pill ${stCls}">${st}</span></td>
				<td class="is-num" style="font-family:var(--swa-font-mono);">${Number(r.crawl_count || 1).toLocaleString('en-US')}</td>
				<td style="font-size:11.5px;white-space:nowrap;">${escHtml(r.last_crawled_at || '—')}</td>
			</tr>`;
		}).join(''));
	};

	const renderGeoPhase4 = (audit = {}, report = {}) => {
		cachedPhase4Audit = audit || {};
		cachedPhase4Report = report || {};

		if (audit.audited_at) {
			$('#swa-geo-p4-time').text(`Cập nhật kiểm tra gần nhất: ${audit.audited_at}`);
		}

		// KPI Summary from real bot logs.
		const byBot = report.by_bot || [];
		let totalCrawls = 0;
		let aiSearchCrawls = 0;
		let totalErrors = 0;
		byBot.forEach((b) => {
			const c = Number(b.total_crawls || 0);
			totalCrawls += c;
			if (b.bot_group === 'ai_search') aiSearchCrawls += c;
			totalErrors += Number(b.error_count || 0);
		});
		const uncrawled = report.uncrawled_important_urls || [];

		$('#swa-geo-p4-logs-badge').text(`${totalCrawls.toLocaleString('en-US')} lượt`);
		$('#swa-geo-p4-uncrawled-badge').text(`${uncrawled.length} URL`);

		$('#swa-geo-p4-kpis').html([
			{ label: 'Tổng lượt Bot Crawl (30 ngày)', val: totalCrawls.toLocaleString('en-US'), cls: '' },
			{ label: 'Lượt AI Search Bot (OAI/Perplexity)', val: aiSearchCrawls.toLocaleString('en-US'), cls: aiSearchCrawls > 0 ? 'is-good' : 'is-warn' },
			{ label: 'Lỗi truy cập Bot (403/404/5xx)', val: totalErrors.toLocaleString('en-US'), cls: totalErrors > 0 ? 'is-bad' : 'is-good' },
			{ label: 'URL quan trọng chưa được AI crawl', val: uncrawled.length.toLocaleString('en-US'), cls: uncrawled.length > 0 ? 'is-warn' : 'is-good' }
		].map((k) => `<div class="swa-kpi-card">
			<div class="swa-kpi-label">${escHtml(k.label)}</div>
			<div class="swa-kpi-value ${k.cls}">${escHtml(k.val)}</div>
		</div>`).join(''));

		// 1. Bot Matrix.
		const matrix = audit.bot_matrix || [];
		if (matrix.length) {
			$('#swa-copy-robots-btn').show();
			$('#swa-geo-p4-matrix-tbody').html(matrix.map((b) => {
				const grpCls = b.group === 'ai_search' ? 'swa-status-ok' : (b.group === 'traditional_search' ? 'swa-status-warn' : '');
				const robBadge = b.robots_allow
					? '<span class="swa-pill swa-status-ok">Allow</span>'
					: '<span class="swa-pill swa-status-bad">Disallow</span>';
				const ps = Number(b.probe_status || 0);
				const psCls = ps >= 200 && ps < 300 ? 'swa-status-ok' : 'swa-status-bad';
				return `<tr>
					<td><strong>${escHtml(b.bot)}</strong></td>
					<td><span class="swa-pill ${grpCls}">${escHtml(b.group_label)}</span></td>
					<td style="font-size:12px;">${escHtml(b.purpose)}</td>
					<td>${robBadge} <span style="font-size:11px;color:var(--swa-color-muted);">(${escHtml(b.robots_src)})</span></td>
					<td class="is-num"><span class="swa-pill ${psCls}">HTTP ${ps}</span></td>
					<td style="font-size:12px;">${escHtml(b.probe_note || '')}</td>
				</tr>`;
			}).join(''));
		}

		// 2. Per-URL Technical Readiness.
		const uChecks = audit.url_checks || [];
		if (uChecks.length) {
			$('#swa-geo-p4-tech-tbody').html(uChecks.map((u) => {
				const st = Number(u.http_status || 0);
				const stCls = st >= 200 && st < 300 ? 'swa-status-ok' : 'swa-status-bad';
				const canonBadge = u.canonical_ok
					? '<span class="swa-pill swa-status-ok">Chuẩn</span>'
					: `<span class="swa-pill swa-status-bad">${u.canonical_val ? 'Lệch URL' : 'Thiếu'}</span>`;
				const schemas = (u.schema_types || []).length
					? (u.schema_types || []).slice(0, 4).map((s) => `<span class="swa-pill">${escHtml(s)}</span>`).join(' ')
					: '<span class="swa-pill swa-status-bad">Không có</span>';
				const entBadge = u.entity_ok
					? `<span class="swa-pill swa-status-ok">Đủ</span>`
					: `<span class="swa-pill swa-status-warn">${escHtml(u.entity_notes || 'Thiếu')}</span>`;
				const accBadge = u.accessible
					? `<span class="swa-pill swa-status-ok">Tốt (${Number(u.word_count || 0)} từ)</span>`
					: `<span class="swa-pill swa-status-bad">${escHtml(u.access_note || 'Lỗi')}</span>`;

				return `<tr>
					<td style="word-break:break-all;font-family:var(--swa-font-mono);font-size:11.5px;"><a href="${escHtml(u.url)}" target="_blank" rel="noopener">${escHtml(u.path || u.url)}</a></td>
					<td class="is-num"><span class="swa-pill ${stCls}">${st}</span></td>
					<td>${canonBadge}</td>
					<td>${schemas}</td>
					<td>${entBadge}</td>
					<td>${accBadge}</td>
				</tr>`;
			}).join(''));
		}

		// 3. Real Bot Logs.
		renderPhase4LogsTable();

		// 4. Uncrawled Important URLs.
		const $uncrawledTbody = $('#swa-geo-p4-uncrawled-tbody');
		if (!uncrawled.length) {
			$uncrawledTbody.html('<tr><td colspan="4">Tất cả URL quan trọng đều đã được AI Search Bot ghé thăm hoặc chưa có dữ liệu link.</td></tr>');
		} else {
			$uncrawledTbody.html(uncrawled.map((u) => {
				const anyBadge = u.any_bot_crawled
					? '<span class="swa-pill swa-status-warn">Google/Bing đã crawl</span>'
					: '<span class="swa-pill swa-status-bad">Chưa bot nào crawl</span>';
				return `<tr>
					<td style="word-break:break-all;font-family:var(--swa-font-mono);font-size:11.5px;"><a href="${escHtml(u.url)}" target="_blank" rel="noopener">${escHtml(u.path || u.url)}</a></td>
					<td class="is-num" style="font-family:var(--swa-font-mono);">${Number(u.impressions || 0).toLocaleString('en-US')}</td>
					<td class="is-num" style="font-family:var(--swa-font-mono);">${Number(u.sessions || 0).toLocaleString('en-US')}</td>
					<td>${anyBadge}</td>
				</tr>`;
			}).join(''));
		}
	};

	$('#swa-run-geo-p4-btn').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang quét Crawlability...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_run_geo_phase4_audit',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0
		}).done((res) => {
			if (res.success) {
				renderGeoPhase4(res.data.audit || {}, res.data.report || {});
				showNotice('Đã hoàn tất kiểm tra AI Crawlability & Technical Readiness (Phase 4)!', 'success');
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Kiểm tra Crawlability & Technical');
		});
	});

	$('#swa-toggle-import-log-btn').on('click', function () {
		$('#swa-import-log-panel').slideToggle(150);
	});

	$('#swa-access-log-file').on('change', function (e) {
		const file = e.target.files?.[0];
		if (!file) return;
		const reader = new FileReader();
		reader.onload = (ev) => {
			$('#swa-access-log-text').val(ev.target?.result || '');
		};
		reader.readAsText(file);
	});

	$('#swa-submit-import-log-btn').on('click', function () {
		const $btn = $(this);
		const rawLog = $('#swa-access-log-text').val() || '';
		if (!rawLog.trim()) {
			showNotice('Vui lòng dán hoặc chọn file Access Log trước.', 'warning');
			return;
		}
		$btn.prop('disabled', true).text('Đang phân tích...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_import_bot_logs',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			raw_log: rawLog
		}).done((res) => {
			if (res.success) {
				const imp = res.data.import || {};
				$('#swa-import-log-status').text(`Đã đọc ${imp.total_lines || 0} dòng → khớp ${imp.matched_bots || 0} bot, lưu ${imp.inserted || 0} lượt crawl.`);
				renderGeoPhase4(cachedPhase4Audit, res.data.report || {});
				showNotice(`Đã import ${imp.inserted || 0} lượt AI/Search Bot từ Access Log!`, 'success');
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).text('Phân tích & Lưu Bot Logs');
		});
	});

	$('#swa-copy-robots-btn').on('click', function () {
		if (!cachedPhase4Audit.suggested_robots) return;
		navigator.clipboard?.writeText(cachedPhase4Audit.suggested_robots);
		showNotice('Đã copy mẫu robots.txt phân biệt AI Search vs Training Bot vào clipboard!', 'success');
	});

	$(document).on('click', '.swa-p4-log-filter', function () {
		$('.swa-p4-log-filter').removeClass('is-active');
		$(this).addClass('is-active');
		currentP4LogFilter = $(this).data('filter') || 'all';
		renderPhase4LogsTable();
	});

	// GEO Phase 5: AI Search Opportunity & Action Plan
	let cachedPhase5 = {};
	let currentP5Filter = 'ALL';

	const renderGeoPhase5Table = () => {
		const items = cachedPhase5.items || [];
		const filtered = currentP5Filter === 'ALL'
			? items
			: items.filter((it) => it.category_key === currentP5Filter);

		const $tbody = $('#swa-geo-p5-tbody');
		if (!filtered.length) {
			$tbody.html('<tr><td colspan="7">Chưa có vấn đề GEO nào thuộc nhóm này (hoặc hãy chạy Phase 1–4 trước để tổng hợp dữ liệu).</td></tr>');
			return;
		}

		$tbody.html(filtered.map((it) => {
			const pr = it.priority || 'P2';
			const pCls = pr === 'P1' ? 'swa-status-bad' : (pr === 'P2' ? 'swa-status-warn' : '');
			const urlCell = it.target_url
				? `<a href="${escHtml(it.target_url)}" target="_blank" rel="noopener">${escHtml(it.target_url)}</a>`
				: '—';
			return `<tr>
				<td><span class="swa-pill ${pCls}"><strong>${escHtml(pr)}</strong></span></td>
				<td>
					<div style="font-weight:700;font-size:12px;color:var(--swa-color-fg);">${escHtml(it.category_label || '')}</div>
					<div style="font-size:11.5px;color:#0f766e;margin-top:2px;">→ ${escHtml(it.direction || '')}</div>
				</td>
				<td style="word-break:break-all;font-family:var(--swa-font-mono);font-size:11.5px;">${urlCell}</td>
				<td style="font-size:12px;">${it.target_query ? escHtml(it.target_query) : '<span style="color:var(--swa-color-muted);">—</span>'}</td>
				<td style="font-size:11.5px;color:#334155;">${escHtml(it.evidence || '')}</td>
				<td style="font-size:11.5px;">
					<div><strong>Nguyên nhân:</strong> ${escHtml(it.cause || '')}</div>
					<div style="margin-top:4px;color:#1d4ed8;"><strong>Xử lý:</strong> ${escHtml(it.solution || '')}</div>
				</td>
				<td style="font-size:11.5px;">${escHtml(it.expected_kpi || '')}</td>
			</tr>`;
		}).join(''));
	};

	const renderGeoPhase5 = (p5 = {}) => {
		cachedPhase5 = p5 || {};
		const counts = p5.counts || {};
		const total = Number(p5.total || 0);
		if (p5.generated_at) {
			$('#swa-geo-p5-time').text(`Tổng hợp gần nhất: ${p5.generated_at} (${total} cơ hội GEO trên 7 nhóm vấn đề)`);
		}

		$('#swa-geo-p5-pills .swa-pill').each(function () {
			const key = $(this).data('p5');
			const cnt = key === 'ALL' ? total : Number(counts[key] || 0);
			$(this).find('.count').text(cnt);
		});

		renderGeoPhase5Table();
	};

	$(document).on('click', '#swa-geo-p5-pills .swa-pill', function () {
		$('#swa-geo-p5-pills .swa-pill').removeClass('is-active');
		$(this).addClass('is-active');
		currentP5Filter = $(this).data('p5') || 'ALL';
		renderGeoPhase5Table();
	});

	$('#swa-run-geo-p5-btn').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang đồng bộ...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_run_geo_phase5',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			days: $('#swa-range-filter').val() || 30
		}).done((res) => {
			if (res.success) {
				renderGeoPhase5(res.data || {});
				showNotice(`Đã tổng hợp ${res.data?.total || 0} nhiệm vụ GEO Phase 5 và đồng bộ sang Tab 04 Action Plan!`, 'success');
				loadDashboard();
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Tổng hợp & Đồng bộ Tab 04 Action Plan');
		});
	});

	let currentGeoOptUrl = '';
	const runGeoOptimize = (url, refresh = false) => {
		currentGeoOptUrl = url;
		$('#swa-geo-opt-title').text(`GEO Content Optimizer: ${url}`);
		$('#swa-geo-opt-body').html('<p>Đang đọc nội dung trang &amp; sinh đề xuất tối ưu GEO bằng Gemini...</p>');
		$('#swa-geo-opt-modal').fadeIn(150);

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_optimize_geo_url',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			url: url,
			refresh: refresh ? 1 : 0
		}).done((res) => {
			if (!res.success) {
				$('#swa-geo-opt-body').html(`<p class="swa-delta-down">${res.data?.message || swaAdmin.i18n.errorGeneric}</p>`);
				return;
			}
			const d = res.data.data || {};
			const faqsText = (d.faq_items || []).map((f) => `Q: ${f.question}\nA: ${f.answer}`).join('\n\n');
			const cs = d.criteria_scores || {};
			const criteriaList = [
				{ key: 'information_gain', label: 'Giá trị thông tin độc đáo (Ưu tiên)', highlight: true },
				{ key: 'answer_readiness', label: 'Mức độ trả lời trực tiếp' },
				{ key: 'topical_coverage', label: 'Độ bao phủ chủ đề' },
				{ key: 'expertise', label: 'Kinh nghiệm & Chuyên môn thực tế' },
				{ key: 'entity_clarity', label: 'Độ rõ ràng thực thể (Thương hiệu/Địa điểm)' },
				{ key: 'factual_accuracy', label: 'Độ chính xác & Cập nhật thông tin' },
				{ key: 'source_attribution', label: 'Nguồn tham khảo đáng tin cậy' },
				{ key: 'content_structure', label: 'Cấu trúc nội dung dễ trích xuất' }
			];

			const scoresHtml = Object.keys(cs).length ? `
				<div style="margin-bottom:14px;padding:12px;border:1px solid var(--swa-color-border);border-radius:8px;background:var(--swa-color-bg);">
					<div style="font-weight:700;font-size:12.5px;margin-bottom:8px;color:var(--swa-color-fg);">Đánh giá 8 tiêu chí chất lượng nội dung GEO (0–100)</div>
					<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;">
						${criteriaList.map((c) => {
				const item = cs[c.key] || {};
				const sc = Number(item.score || 0);
				const bCls = sc >= 75 ? 'swa-badge--A' : (sc >= 50 ? 'swa-badge--D' : 'swa-badge--C');
				return `
								<div style="padding:7px 9px;background:#fff;border:1px solid ${c.highlight ? '#d97706' : '#e2e8f0'};border-radius:6px;font-size:11.5px;">
									<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2px;">
										<strong>${c.label}</strong>
										<span class="swa-badge ${bCls}">${sc}/100</span>
									</div>
									<div style="color:#475569;">${item.note || '—'}</div>
								</div>
							`;
			}).join('')}
					</div>
				</div>
			` : '';

			const igIdeas = (d.information_gain_ideas || []).join('\n- ');
			const block = (label, id, content, rows = 3) => `
				<div style="margin-bottom:12px;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
						<label style="margin:0;">${label}</label>
						<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="${id}" style="height:24px;padding:0 8px;font-size:11px;">Sao chép</button>
					</div>
					<textarea id="${id}" rows="${rows}" readonly style="font-family:var(--swa-font-mono);font-size:12px;"></textarea>
				</div>
			`;
			const titleLen = (d.suggested_title || '').length;
			const metaLen = (d.suggested_meta || '').length;
			$('#swa-geo-opt-body').html(
				scoresHtml +
				(igIdeas ? block('Điểm nhấn thông tin độc đáo cần bổ sung (Thông tin thực tế / Khác biệt)', 'geo-opt-ig', '', 4) : '') +
				block(`1a. Tiêu đề SEO chuẩn (H1 = Meta Title — ${titleLen} ký tự)`, 'geo-opt-title', '', 2) +
				block(`1b. Meta Description chuẩn (${metaLen} ký tự)`, 'geo-opt-meta', '', 2) +
				block('1c. Thẻ H2 (Dạng câu hỏi tự nhiên)', 'geo-opt-h2', '', 2) +
				block('2. Đoạn trả lời trực tiếp (40–60 từ — dán ngay đầu bài)', 'geo-opt-direct', '', 3) +
				block('3. Bảng tóm tắt / Danh sách HTML (cho AI dễ trích xuất)', 'geo-opt-table', '', 5) +
				block('4. Bộ câu hỏi FAQ (Hỏi–Đáp)', 'geo-opt-faq', '', 5) +
				block('5. Mã Schema FAQPage (JSON-LD)', 'geo-opt-schema', '', 5)
			);
			if (igIdeas) $('#geo-opt-ig').val(`- ${igIdeas}`);
			$('#geo-opt-title').val(d.suggested_title || '');
			$('#geo-opt-meta').val(d.suggested_meta || '');
			$('#geo-opt-h2').val(d.suggested_h2 || '');
			$('#geo-opt-direct').val(d.direct_answer || '');
			$('#geo-opt-table').val(d.summary_table_html || '');
			$('#geo-opt-faq').val(faqsText);
			$('#geo-opt-schema').val(d.faq_schema_json || '');
		}).fail(() => {
			$('#swa-geo-opt-body').html(`<p class="swa-delta-down">${swaAdmin.i18n.errorGeneric}</p>`);
		});
	};

	$(document).on('click', '.swa-geo-opt-btn', function () {
		runGeoOptimize($(this).data('url'), false);
	});

	$('#swa-geo-opt-regen').on('click', function () {
		if (currentGeoOptUrl) runGeoOptimize(currentGeoOptUrl, true);
	});

	$(document).on('click', '.swa-copy-field-btn', function () {
		const el = document.getElementById($(this).data('target'));
		if (!el) return;
		el.select();
		navigator.clipboard?.writeText(el.value);
		$(this).text('Đã copy!');
		setTimeout(() => $(this).text('Copy'), 1200);
	});

	$(document).on('click', '.swa-quick-task-btn', function () {
		const $btn = $(this);
		const baseline = {};
		if ($btn.data('clicks') !== undefined) baseline.clicks = $btn.data('clicks');
		if ($btn.data('pos') !== undefined) baseline.position = $btn.data('pos');
		if ($btn.data('sessions') !== undefined) baseline.sessions = $btn.data('sessions');

		openActionModal({
			title: $btn.data('title') || '',
			priority: $btn.data('priority') || 'P2',
			target_url: $btn.data('url') || '',
			target_query: $btn.data('query') || '',
			evidence: $btn.data('evidence') || '',
			baseline_json: Object.keys(baseline).length ? JSON.stringify(baseline) : ''
		});
	});

	$(document).on('click', '.swa-edit-action-btn', function () {
		const id = Number($(this).data('id'));
		const act = cachedActions.find((a) => a.id === id);
		if (!act) return;
		openActionModal({
			id: act.id,
			title: act.title,
			priority: act.priority,
			status: act.status,
			target_url: act.target_url,
			target_query: act.target_query,
			evidence: act.evidence,
			cause: act.cause,
			solution: act.solution,
			expected_kpi: act.expected_kpi,
			measurement_method: act.measurement_method,
			baseline_json: act.baseline && Object.keys(act.baseline).length ? JSON.stringify(act.baseline) : ''
		});
	});

	$('#swa-action-form').on('submit', function (e) {
		e.preventDefault();
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_save_action',
			nonce: swaAdmin.nonce,
			id: $('#swa-act-id').val() || 0,
			site_id: $('#swa-site-filter').val() || 0,
			priority: $('#swa-act-priority').val(),
			status: $('#swa-act-status').val(),
			title: $('#swa-act-title').val(),
			target_url: $('#swa-act-url').val(),
			target_query: $('#swa-act-query').val(),
			evidence: $('#swa-act-evidence').val(),
			cause: $('#swa-act-cause').val(),
			solution: $('#swa-act-solution').val(),
			expected_kpi: $('#swa-act-kpi').val(),
			measurement_method: $('#swa-act-measure').val(),
			baseline_json: $('#swa-act-baseline').val()
		}).done((res) => {
			if (res.success) {
				closeModal();
				showNotice('Đã lưu nhiệm vụ SEO vào Action Plan.', 'success');
				loadDashboard();
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		});
	});

	$(document).on('change', '.swa-action-status-select', function () {
		const id = $(this).data('id');
		const status = $(this).val();
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_update_action_status',
			nonce: swaAdmin.nonce,
			id,
			status
		}).done((res) => {
			if (res.success) {
				showNotice('Đã cập nhật trạng thái nhiệm vụ.', 'success');
				loadDashboard();
			}
		});
	});

	$(document).on('click', '.swa-postfix-close-btn', function () {
		const $btn = $(this);
		const id = $btn.data('id');
		$btn.prop('disabled', true).text('Đang đóng...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_update_action_status',
			nonce: swaAdmin.nonce,
			id,
			status: 'closed'
		}).done((res) => {
			if (res.success) {
				showNotice('Đã đóng task và lưu xác minh đạt chuẩn.', 'success');
				loadDashboard();
			} else {
				$btn.prop('disabled', false).text('Đóng task');
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail(() => {
			$btn.prop('disabled', false).text('Đóng task');
			showNotice(swaAdmin.i18n.errorGeneric, 'error');
		});
	});

	$(document).on('click', '.swa-postfix-rescan-btn', function () {
		const $btn = $(this);
		const id = $btn.data('id');
		const days = $('#swa-range-filter').val() || 28;
		$btn.prop('disabled', true).text('Đang quét...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_rescan_reopen_action',
			nonce: swaAdmin.nonce,
			id,
			days
		}).done((res) => {
			if (res.success) {
				showNotice('Đã quét lại HTML/CRO/Keyword Mapping, cập nhật Nguyên nhân & Giải pháp và chuyển task sang trạng thái Cần làm lại.', 'success');
				loadDashboard();
			} else {
				$btn.prop('disabled', false).text('Quét làm lại');
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail(() => {
			$btn.prop('disabled', false).text('Quét làm lại');
			showNotice(swaAdmin.i18n.errorGeneric, 'error');
		});
	});

	$(document).on('click', '.swa-delete-action-btn', function () {
		if (!window.confirm('Bạn có chắc muốn xóa nhiệm vụ này?')) return;
		const id = $(this).data('id');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_delete_action',
			nonce: swaAdmin.nonce,
			id
		}).done((res) => {
			if (res.success) {
				showNotice('Đã xóa nhiệm vụ khỏi Action Plan.', 'success');
				loadDashboard();
			}
		});
	});

	// Low CTR Page Scanner & Optimizer Modal
	let currentCtrUrl = '';
	const runLowCtrAnalyze = (url, refresh = false) => {
		currentCtrUrl = url;
		$('#swa-ctr-opt-title').text(`Phân tích & Giải pháp Tăng Click: ${url}`);
		$('#swa-ctr-opt-body').html('<p>Đang quét HTML trang, đối chiếu từ khóa GSC và sinh giải pháp tăng CTR...</p>');
		$('#swa-ctr-opt-modal').fadeIn(150);

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_analyze_low_ctr',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			url,
			refresh: refresh ? 1 : 0
		}).done((res) => {
			if (!res.success) {
				$('#swa-ctr-opt-body').html(`<p class="swa-delta-down">${escHtml(res.data?.message || swaAdmin.i18n.errorGeneric)}</p>`);
				return;
			}
			const d = res.data?.data || {};
			const issuesHtml = (d.issues || []).length
				? `<ul style="margin:4px 0 0 18px;color:#b91c1c;font-size:12px;">${d.issues.map((i) => `<li>${escHtml(i)}</li>`).join('')}</ul>`
				: '<div style="color:#047857;font-size:12px;">Title, Meta & Rich Snippets cơ bản đã ổn.</div>';

			const topQHtml = (d.top_queries || []).slice(0, 5).map((q) => `
				<tr>
					<td><strong>${escHtml(q.query)}</strong></td>
					<td class="is-num">${fmtNum(q.impressions)}</td>
					<td class="is-num">${fmtNum(q.clicks)}</td>
					<td class="is-num">${q.ctr}%</td>
					<td class="is-num">${q.position}</td>
				</tr>
			`).join('');

			const ai = d.ai || null;
			const aiHtml = ai ? `
				<div style="margin-top:14px;padding:12px;border:1px solid #d97706;border-radius:8px;background:#fffbeb;">
					<div style="font-weight:700;font-size:12.5px;margin-bottom:6px;color:#92400e;">Chẩn đoán AI & Đề xuất viết lại Title / Meta tăng CTR</div>
					<p style="font-size:12px;margin:0 0 10px;color:#1e293b;">${escHtml(ai.diagnosis || '')}</p>
					<div style="font-weight:600;font-size:12px;margin-bottom:4px;">3 Phương án Title mới (bấm Sao chép):</div>
					${(ai.title_variants || []).map((tv, idx) => `
						<div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">
							<input type="text" id="swa-ctr-t-${idx}" readonly value="${escHtml(tv.title || '')}" style="flex:1;font-size:12px;padding:5px 8px;background:#fff;border:1px solid #cbd5e1;border-radius:5px;" />
							<span style="font-size:11px;color:#475569;min-width:120px;">${escHtml(tv.angle || '')} (${(tv.title || '').length} ký tự)</span>
							<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-ctr-t-${idx}" style="height:26px;padding:0 8px;font-size:11px;">Sao chép</button>
						</div>
					`).join('')}
					<div style="font-weight:600;font-size:12px;margin:10px 0 4px;">2 Phương án Meta Description mới:</div>
					${(ai.meta_variants || []).map((mv, idx) => `
						<div style="display:flex;gap:8px;align-items:flex-start;margin-bottom:6px;">
							<textarea id="swa-ctr-m-${idx}" rows="2" readonly style="flex:1;font-size:12px;padding:5px 8px;background:#fff;border:1px solid #cbd5e1;border-radius:5px;">${escHtml(mv.meta || '')}</textarea>
							<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-ctr-m-${idx}" style="height:26px;padding:0 8px;font-size:11px;">Sao chép</button>
						</div>
					`).join('')}
					${(ai.h2_suggestions || []).length ? `
						<div style="font-weight:600;font-size:12px;margin:12px 0 6px;">Gợi ý tối ưu thẻ H2 (Copy-ready):</div>
						${ai.h2_suggestions.map((hs, idx) => {
							const isAdd = hs.type === 'add';
							const badgeStyle = isAdd
								? 'background:#dcfce7;color:#166534;border:1px solid #86efac;'
								: 'background:#dbeafe;color:#1e40af;border:1px solid #93c5fd;';
							const badgeLabel = isAdd ? 'Bổ sung H2 mới' : 'Viết lại H2 hiện có';
							return `
								<div style="padding:8px 10px;margin-bottom:8px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;">
									<div style="display:flex;align-items:center;gap:8px;margin-bottom:5px;flex-wrap:wrap;">
										<span style="font-size:10.5px;font-weight:700;padding:1px 7px;border-radius:999px;${badgeStyle}">${badgeLabel}</span>
										${hs.current_h2 ? `<span style="font-size:11px;color:#64748b;">H2 hiện tại: <s>${escHtml(hs.current_h2)}</s></span>` : ''}
									</div>
									<div style="display:flex;gap:8px;align-items:center;">
										<input type="text" id="swa-ctr-h2-${idx}" readonly value="${escHtml(hs.proposed_h2 || '')}" style="flex:1;font-size:12px;font-weight:600;padding:5px 8px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:5px;" />
										<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-ctr-h2-${idx}" style="height:26px;padding:0 8px;font-size:11px;">Sao chép</button>
									</div>
									${hs.intro_paragraph ? `
										<div style="margin-top:6px;font-size:11px;color:#475569;font-weight:600;">Đoạn mở đầu gợi ý (1–2 câu):</div>
										<div style="display:flex;gap:8px;align-items:flex-start;margin-top:3px;">
											<textarea id="swa-ctr-h2p-${idx}" rows="2" readonly style="flex:1;font-size:12px;padding:5px 8px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:5px;">${escHtml(hs.intro_paragraph)}</textarea>
											<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-ctr-h2p-${idx}" style="height:26px;padding:0 8px;font-size:11px;">Sao chép</button>
										</div>
									` : ''}
									${hs.reason ? `<div style="margin-top:4px;font-size:11px;color:#64748b;">${escHtml(hs.reason)}</div>` : ''}
								</div>
							`;
						}).join('')}
					` : ''}
					${ai.rich_snippet_idea ? `<div style="margin-top:8px;font-size:12px;"><strong>Gợi ý Rich Snippet Schema:</strong> ${escHtml(ai.rich_snippet_idea)}</div>` : ''}
					${(ai.action_checklist || []).length ? `<div style="margin-top:8px;font-size:12px;"><strong>Việc cần làm ngay:</strong><ul style="margin:4px 0 0 18px;">${ai.action_checklist.map((a) => `<li>${escHtml(a)}</li>`).join('')}</ul></div>` : ''}
				</div>
			` : (d.ai_error
				? `<div style="margin-top:12px;padding:10px 12px;border:1px solid #f59e0b;border-radius:8px;background:#fffbeb;font-size:12px;color:#92400e;"><strong>Chưa tạo được phương án Title &amp; Meta bằng AI:</strong> ${escHtml(d.ai_error)}</div>`
				: (d.has_gemini_key
					? `<div style="margin-top:12px;font-size:12px;color:var(--swa-color-muted);"><em>AI chưa tạo được phương án cho trang này. Vui lòng bấm Quét lại để thử lại.</em></div>`
					: `<div style="margin-top:12px;font-size:12px;color:var(--swa-color-muted);"><em>Nhập Google Gemini API Key trong Settings để AI tự viết sẵn 3 phương án Title &amp; Meta tăng CTR.</em></div>`));

			const ruleActionsHtml = (d.actions || []).length
				? `<div style="margin-top:10px;font-size:12px;"><strong>Giải pháp kỹ thuật On-page:</strong><ul style="margin:4px 0 0 18px;">${d.actions.map((a) => `<li>${escHtml(a)}</li>`).join('')}</ul></div>`
				: '';

			$('#swa-ctr-opt-body').html(`
				<div style="padding:10px 12px;border:1px solid var(--swa-color-border);border-radius:8px;background:var(--swa-color-bg);font-size:12px;">
					<div><strong>Title hiện tại (${d.title_len || 0} ký tự):</strong> ${escHtml(d.title || '(Trống)')}</div>
					<div style="margin-top:4px;"><strong>Meta hiện tại (${d.meta_len || 0} ký tự):</strong> ${escHtml(d.meta_desc || '(Trống)')}</div>
					<div style="margin-top:4px;"><strong>Schema hiện có:</strong> ${(d.schema_types || []).length ? escHtml(d.schema_types.join(', ')) : 'Chưa có'}</div>
					<div style="margin-top:8px;"><strong>Vấn đề khiến CTR thấp:</strong>${issuesHtml}</div>
					${ruleActionsHtml}
				</div>
				${topQHtml ? `
					<div style="margin-top:12px;">
						<strong style="font-size:12px;">Top từ khóa đang gây nhiều Impressions nhưng ít Click:</strong>
						<table class="swa-lp-table" style="margin-top:6px;">
							<thead><tr><th>Từ khóa</th><th class="is-num">Impr.</th><th class="is-num">Clicks</th><th class="is-num">CTR</th><th class="is-num">Pos.</th></tr></thead>
							<tbody>${topQHtml}</tbody>
						</table>
					</div>
				` : ''}
				${aiHtml}
			`);
		}).fail(() => {
			$('#swa-ctr-opt-body').html(`<p class="swa-delta-down">${swaAdmin.i18n.errorGeneric}</p>`);
		});
	};

	$(document).on('click', '.swa-ctr-scan-btn', function () {
		const url = $(this).data('url');
		if (url) runLowCtrAnalyze(url, false);
	});

	$('#swa-ctr-opt-regen').on('click', function () {
		if (currentCtrUrl) runLowCtrAnalyze(currentCtrUrl, true);
	});

	// Growth Roadmap (Tab 09)
	let cachedRoadmap = {};

	const renderRoadmapAiBrief = (brief) => {
		if (!brief || !brief.executive_summary) {
			$('#swa-roadmap-ai-card').hide();
			return;
		}
		$('#swa-roadmap-ai-time').text(brief.generated_at ? `Tạo lúc: ${brief.generated_at}` : '');
		$('#swa-roadmap-ai-body').html(`
			<p style="margin:0 0 10px;"><strong>Tổng quan chiến lược:</strong> ${escHtml(brief.executive_summary)}</p>
			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:10px;">
				<div style="padding:8px 10px;background:var(--swa-color-bg);border-radius:6px;"><strong>0–30 ngày:</strong><br>${escHtml(brief.d30_focus || '')}</div>
				<div style="padding:8px 10px;background:var(--swa-color-bg);border-radius:6px;"><strong>31–60 ngày:</strong><br>${escHtml(brief.d60_focus || '')}</div>
				<div style="padding:8px 10px;background:var(--swa-color-bg);border-radius:6px;"><strong>61–90 ngày:</strong><br>${escHtml(brief.d90_focus || '')}</div>
			</div>
			<div style="font-size:12px;">
				<div><strong>Đòn bẩy ROI cao nhất:</strong> ${escHtml(brief.biggest_lever || '')}</div>
				<div style="margin-top:4px;color:#b45309;"><strong>Rủi ro cần theo dõi:</strong> ${escHtml(brief.risk_to_watch || '')}</div>
			</div>
		`);
		$('#swa-roadmap-ai-card').show();
	};

	const renderRoadmapTab = (rm = {}) => {
		cachedRoadmap = rm || {};
		const b = rm.baseline || {};
		const t = rm.targets || {};
		const d30 = t.d30 || {};
		const d60 = t.d60 || {};
		const d90 = t.d90 || {};

		$('#swa-roadmap-summary').text(
			`Tiến độ tổng thể: ${rm.overall_done || 0}/${rm.overall_total || 0} nhiệm vụ hoàn thành (${rm.overall_pct || 0}%) · Đồng bộ 2 chiều với Tab 04 Action Plan.`
		);

		const metrics = [
			{ key: 'clicks', label: 'Lượt nhấp GSC (28 ngày)', suffix: '' },
			{ key: 'sessions', label: 'Phiên tự nhiên (GA4)', suffix: '' },
			{ key: 'key_events', label: 'Chuyển đổi / Leads (GA4)', suffix: '' },
			{ key: 'top10_urls', label: 'Số URL nằm trong Top 10', suffix: ' URL' },
			{ key: 'ai_cite', label: 'Tỷ lệ AI trích dẫn Domain (%)', suffix: '%' }
		];

		$('#swa-roadmap-kpi-tbody').html(metrics.map((m) => `
			<tr>
				<td><strong>${m.label}</strong></td>
				<td class="is-num" style="font-family:var(--swa-font-mono);font-weight:700;">${fmtNum(b[m.key] || 0)}${m.suffix}</td>
				<td class="is-num"><input type="number" step="${m.key === 'ai_cite' ? '0.1' : '1'}" class="swa-rm-target" data-stage="d30" data-metric="${m.key}" value="${Number(d30[m.key] || 0)}" style="width:92px;text-align:right;padding:4px 6px;font-family:var(--swa-font-mono);" /></td>
				<td class="is-num"><input type="number" step="${m.key === 'ai_cite' ? '0.1' : '1'}" class="swa-rm-target" data-stage="d60" data-metric="${m.key}" value="${Number(d60[m.key] || 0)}" style="width:92px;text-align:right;padding:4px 6px;font-family:var(--swa-font-mono);" /></td>
				<td class="is-num"><input type="number" step="${m.key === 'ai_cite' ? '0.1' : '1'}" class="swa-rm-target" data-stage="d90" data-metric="${m.key}" value="${Number(d90[m.key] || 0)}" style="width:92px;text-align:right;padding:4px 6px;font-family:var(--swa-font-mono);" /></td>
			</tr>
		`).join(''));

		renderRoadmapAiBrief(rm.ai_brief || null);

		const stages = rm.stages || [];
		$('#swa-roadmap-stages').html(stages.map((st) => {
			const tasksHtml = (st.tasks || []).length
				? st.tasks.map((tk) => {
					const prCls = tk.priority === 'P1' ? 'swa-status-bad' : (tk.priority === 'P2' ? 'swa-status-warn' : '');
					const isDone = tk.status === 'done' || tk.status === 'closed';
					return `
						<div style="padding:9px 10px;border:1px solid var(--swa-color-border);border-radius:6px;margin-bottom:8px;background:${isDone ? '#f8fafc' : '#fff'};opacity:${isDone ? '0.72' : '1'};">
							<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
								<div style="font-size:12px;font-weight:600;text-decoration:${isDone ? 'line-through' : 'none'};">
									<span class="swa-pill ${prCls}" style="margin-right:4px;">${escHtml(tk.priority)}</span>
									${escHtml(tk.title)}
								</div>
								<select class="swa-roadmap-status-select" data-id="${tk.id}" style="height:24px;font-size:11px;padding:0 4px;">
									<option value="todo" ${tk.status === 'todo' ? 'selected' : ''}>Cần làm</option>
									<option value="in_progress" ${tk.status === 'in_progress' ? 'selected' : ''}>Đang làm</option>
									<option value="done" ${tk.status === 'done' ? 'selected' : ''}>Hoàn thành</option>
									<option value="closed" ${tk.status === 'closed' ? 'selected' : ''}>Đã đóng (Verified)</option>
								</select>
							</div>
							${tk.target_url ? `<div style="font-size:11px;font-family:var(--swa-font-mono);color:var(--swa-color-muted);margin-top:4px;word-break:break-all;">${escHtml(tk.target_url)}</div>` : ''}
							${tk.expected_kpi ? `<div style="font-size:11px;color:#0f766e;margin-top:3px;">KPI: ${escHtml(tk.expected_kpi)}</div>` : ''}
						</div>
					`;
				}).join('')
				: '<p style="font-size:12px;color:var(--swa-color-muted);">Chưa có nhiệm vụ nào ở chặng này.</p>';

			return `
				<div class="swa-card" style="display:flex;flex-direction:column;">
					<div style="margin-bottom:10px;">
						<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
							<h3 style="margin:0;font-size:13.5px;">${escHtml(st.title)}</h3>
							<span class="swa-period-badge">${st.done}/${st.total} (${st.pct_done}%)</span>
						</div>
						<p style="font-size:11.5px;color:var(--swa-color-muted);margin:0 0 8px;">${escHtml(st.subtitle)}</p>
						<div class="swa-dist-bar"><div class="swa-dist-fill swa-dist-fill--A" style="width:${st.pct_done}%;"></div></div>
					</div>
					<div style="max-height:460px;overflow-y:auto;">${tasksHtml}</div>
				</div>
			`;
		}).join(''));
	};

	$('#swa-save-roadmap-targets-btn').on('click', function () {
		const targets = { d30: {}, d60: {}, d90: {} };
		$('.swa-rm-target').each(function () {
			const st = $(this).data('stage');
			const mt = $(this).data('metric');
			if (targets[st]) targets[st][mt] = $(this).val();
		});
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang lưu...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_save_roadmap_targets',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			targets
		}).done((res) => {
			if (res.success) {
				showNotice('Đã lưu mục tiêu KPI Growth Roadmap 30–60–90 ngày!', 'success');
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Lưu mục tiêu KPI');
		});
	});

	$('#swa-gen-roadmap-ai-btn').on('click', function () {
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang lập chiến lược...');
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_generate_roadmap_ai',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			days: $('#swa-range-filter').val() || 28
		}).done((res) => {
			if (res.success) {
				renderRoadmapAiBrief(res.data?.ai_brief || null);
				showNotice('Đã tạo Chiến lược Growth Roadmap 30–60–90 ngày bằng Gemini!', 'success');
			} else {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
			}
		}).fail((jqXHR, textStatus, errorThrown) => {
			const serverMsg = jqXHR.responseJSON?.data?.message;
			const httpInfo = jqXHR.status ? `HTTP ${jqXHR.status}${errorThrown ? ` (${errorThrown})` : ''}` : textStatus;
			const detail = serverMsg || (httpInfo ? `${swaAdmin.i18n.errorGeneric} [${httpInfo}]` : swaAdmin.i18n.errorGeneric);
			showNotice(detail, 'error');
		}).always(() => {
			$btn.prop('disabled', false).find('span').text('Tạo chiến lược AI (Gemini)');
		});
	});

	$('#swa-copy-roadmap-md-btn').on('click', function () {
		const domain = $('#swa-site-filter option:selected').text().trim();
		const stages = cachedRoadmap.stages || [];
		let md = `# Growth Roadmap 30-60-90 ngày — ${domain}\n\n`;
		stages.forEach((st) => {
			md += `## ${st.title} (${st.done}/${st.total} - ${st.pct_done}%)\n`;
			(st.tasks || []).forEach((tk) => {
				const mark = (tk.status === 'done' || tk.status === 'closed') ? 'x' : ' ';
				md += `- [${mark}] [${tk.priority}] ${tk.title}${tk.target_url ? ` (${tk.target_url})` : ''}\n`;
			});
			md += '\n';
		});
		navigator.clipboard?.writeText(md);
		showNotice('Đã copy toàn bộ Growth Roadmap (Markdown) vào clipboard!', 'success');
	});

	$(document).on('change', '.swa-roadmap-status-select', function () {
		const id = $(this).data('id');
		const status = $(this).val();
		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_update_action_status',
			nonce: swaAdmin.nonce,
			id,
			status
		}).done((res) => {
			if (res.success) {
				showNotice('Đã cập nhật trạng thái nhiệm vụ (đồng bộ Tab 04 & Growth Roadmap).', 'success');
				loadDashboard();
			}
		});
	});

	// Top 10 Push Scanner (Headings H1-H3, Deep Section & 3-5 Internal Links)
	let currentTop10Url = '';
	let currentTop10Query = '';
	let currentTop10TaskTitle = '';
	let currentTop10TaskCause = '';

	const runTop10PushAnalyze = (url, query = '', refresh = false, taskTitle = '', taskCause = '') => {
		currentTop10Url = url;
		currentTop10Query = query || '';
		currentTop10TaskTitle = taskTitle || '';
		currentTop10TaskCause = taskCause || '';
		$('#swa-top10-opt-title').text(`Quét & Gợi ý: ${taskTitle || query || url}`);
		$('#swa-top10-opt-body').html('<p>Đang quét trang mục tiêu, đối chiếu Nguyên nhân gốc &amp; tổng hợp gợi ý xử lý từ Gemini AI...</p>');
		$('#swa-top10-opt-modal').fadeIn(150);

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_analyze_top10_push',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			url,
			query: currentTop10Query,
			task_title: currentTop10TaskTitle,
			task_cause: currentTop10TaskCause,
			refresh: refresh ? 1 : 0
		}).done((res) => {
			if (!res.success) {
				$('#swa-top10-opt-body').html(`<p class="swa-delta-down">${escHtml(res.data?.message || swaAdmin.i18n.errorGeneric)}</p>`);
				return;
			}
			const d = res.data?.data || {};
			const issueType = d.issue_type || 'content';
			const showIl = d.show_internal_links !== false && issueType !== 'cro' && issueType !== 'ctr' && issueType !== 'technical';
			const yn = (ok) => ok ? '<span class="swa-pill swa-status-ok">Có</span>' : '<span class="swa-pill swa-status-bad">Chưa có</span>';
			const km = d.keyword_mapping || null;
			const showKm = km && (!km.aligned || issueType === 'content' || issueType === 'cannibalization');
			const kmHtml = showKm ? `
				<div style="margin-bottom:12px;padding:10px 12px;border-radius:8px;font-size:12px;border:1px solid ${km.aligned ? '#10b981' : '#dc2626'};background:${km.aligned ? '#ecfdf5' : '#fef2f2'};">
					<div style="font-weight:700;color:${km.aligned ? '#065f46' : '#991b1b'};margin-bottom:4px;">
						${km.aligned ? 'Keyword Mapping (WP-Admin): KHỚP FOCUS KEYWORD' : 'CẢNH BÁO LỆCH FOCUS KEYWORD (WP-ADMIN)'}
					</div>
					<div><strong>Focus Keyword (WP-Admin):</strong> <code>${escHtml(km.primary_keyword)}</code></div>
					<div style="margin-top:3px;"><strong>Query đang xét:</strong> <code>${escHtml(d.query)}</code></div>
					${!km.aligned ? `<div style="margin-top:6px;color:#991b1b;"><strong>Lý do:</strong> ${escHtml(km.reason)}.<br><strong>Khuyến nghị:</strong> Không nên nhồi query này làm từ khóa chính của trang; giữ Title/H1 theo <code>${escHtml(km.primary_keyword)}</code> và ${km.recommended_url ? `đặt Internal Link anchor <code>${escHtml(d.query)}</code> trỏ về <a href="${escHtml(km.recommended_url)}" target="_blank" rel="noopener">${escHtml(km.recommended_url)}</a>` : `tạo 1 trang/bài viết chuyên biệt cho <code>${escHtml(d.query)}</code> rồi đặt Internal Link trỏ sang (nếu có nhu cầu thực tế)`}.</div>` : ''}
				</div>
			` : '';

			let summaryInnerHtml = '';
			if (issueType === 'cro') {
				const hs = d.hero_snapshot || null;
				const hsParts = [];
				if (hs?.above_fold_ctas?.length) hsParts.push(`CTA: <code>${escHtml(hs.above_fold_ctas.slice(0, 2).join(', '))}</code>`);
				if (hs?.price_snippets?.length) hsParts.push(`Giá: <code>${escHtml(hs.price_snippets.slice(0, 2).join(', '))}</code>`);
				if (hs?.trust_snippets?.length) hsParts.push(`Trust: <code>${escHtml(hs.trust_snippets.slice(0, 2).join(', '))}</code>`);
				summaryInnerHtml = `
					<div><strong>URL:</strong> <a href="${escHtml(d.url)}" target="_blank" rel="noopener">${escHtml(d.url)}</a> · Số từ: <strong>${fmtNum(d.word_count || 0)}</strong></div>
					${d.cro_audit ? `
						<div style="margin-top:8px;padding-top:8px;border-top:1px dashed var(--swa-color-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
							<strong>SXO &amp; Chuyển đổi:</strong>
							<span>CTA Above-fold: ${yn(d.cro_audit.has_above_fold_cta)}</span>
							<span>Chat/WhatsApp: ${yn(d.cro_audit.has_whatsapp_or_chat)}</span>
							<span>Form đặt: ${yn(d.cro_audit.has_booking_form)}</span>
							<span>Giá minh bạch: ${yn(d.cro_audit.has_pricing_info)}</span>
							<span>Trust/Review: ${yn(d.cro_audit.has_trust_signals)}</span>
							<span>FAQPage Schema: ${yn(d.has_faq_schema)}</span>
							<span>Commercial Schema: ${yn(d.has_commercial_schema)}</span>
						</div>
					` : ''}
					${hsParts.length ? `<div style="margin-top:6px;font-size:11.5px;color:#065f46;"><strong>Hero đã nhận diện:</strong> ${hsParts.join(' · ')}</div>` : ''}
				`;
			} else if (issueType === 'ctr') {
				const tLen = Number(d.title_len || (d.title || '').length);
				const mLen = Number(d.meta_len || (d.meta_desc || '').length);
				summaryInnerHtml = `
					<div><strong>URL:</strong> <a href="${escHtml(d.url)}" target="_blank" rel="noopener">${escHtml(d.url)}</a></div>
					<div style="margin-top:6px;"><strong>SEO Title (${tLen} ký tự):</strong> ${d.title ? escHtml(d.title) : '<em>Trống</em>'}</div>
					<div style="margin-top:4px;"><strong>Meta Description (${mLen} ký tự):</strong> ${d.meta_desc ? escHtml(d.meta_desc) : '<em>Trống</em>'} ${d.meta_echoes_title ? '<span class="swa-pill swa-status-bad">Lặp lại Title</span>' : ''}</div>
					<div style="margin-top:6px;display:flex;gap:12px;flex-wrap:wrap;">
						<span>FAQPage Schema: ${yn(d.has_faq_schema)}</span>
						<span>Commercial Schema: ${yn(d.has_commercial_schema)}</span>
					</div>
				`;
			} else if (issueType === 'technical') {
				summaryInnerHtml = `
					<div><strong>URL:</strong> <a href="${escHtml(d.url)}" target="_blank" rel="noopener">${escHtml(d.url)}</a> · Số từ: <strong>${fmtNum(d.word_count || 0)}</strong></div>
					<div style="margin-top:6px;display:flex;gap:12px;flex-wrap:wrap;">
						<span>FAQPage Schema: ${yn(d.has_faq_schema)}</span>
						<span>H1: <strong>${(d.h1 || []).length}</strong></span>
						<span>H2: <strong>${(d.h2 || []).length}</strong></span>
					</div>
				`;
			} else {
				summaryInnerHtml = `
					<div><strong>URL:</strong> <a href="${escHtml(d.url)}" target="_blank" rel="noopener">${escHtml(d.url)}</a></div>
					<div style="margin-top:4px;"><strong>Focus Keyword:</strong> <code>${escHtml(d.focus_keyword || d.primary_keyword || d.query || '—')}</code>${d.gsc_query && d.gsc_query !== (d.focus_keyword || d.primary_keyword) ? ` · <strong>Query GSC:</strong> <code>${escHtml(d.gsc_query)}</code>` : ''} · Số từ: <strong>${fmtNum(d.word_count || 0)}</strong> · Số lần lặp FK: <strong>${d.kw_count || 0}</strong></div>
					<div style="margin-top:6px;display:flex;gap:12px;flex-wrap:wrap;">
						<span>Title: ${yn(d.kw_in_title)}</span>
						<span>H1: ${yn(d.kw_in_h1)}</span>
						<span>H2: ${yn(d.kw_in_h2)}</span>
						<span>FAQPage Schema: ${yn(d.has_faq_schema)}</span>
					</div>
					<div style="margin-top:8px;"><strong>SEO Title hiện tại (${Number(d.title_len || (d.title || '').length)} ký tự):</strong> ${d.title ? escHtml(d.title) : '<em>Trống</em>'}</div>
					<div style="margin-top:4px;"><strong>H1 hiện tại (${(d.h1 || []).length}):</strong> ${(d.h1 || []).length ? escHtml(d.h1.join(' | ')) : '<em>Trống</em>'}</div>
					<div style="margin-top:4px;"><strong>H2 hiện tại (${(d.h2 || []).length}):</strong> ${(d.h2 || []).length ? escHtml(d.h2.slice(0, 8).join(' · ')) : '<em>Trống</em>'}</div>
					${(d.h3 || []).length ? `<div style="margin-top:4px;"><strong>H3 hiện tại (${d.h3.length}):</strong> ${escHtml(d.h3.slice(0, 8).join(' · '))}</div>` : ''}
					${d.cro_audit ? `
						<div style="margin-top:8px;padding-top:8px;border-top:1px dashed var(--swa-color-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
							<strong>SXO &amp; Chuyển đổi:</strong>
							<span>CTA Above-fold: ${yn(d.cro_audit.has_above_fold_cta)}</span>
							<span>Chat/WhatsApp: ${yn(d.cro_audit.has_whatsapp_or_chat)}</span>
							<span>Form đặt: ${yn(d.cro_audit.has_booking_form)}</span>
							<span>Giá minh bạch: ${yn(d.cro_audit.has_pricing_info)}</span>
							<span>Trust/Review: ${yn(d.cro_audit.has_trust_signals)}</span>
						</div>
					` : ''}
				`;
			}

			const headingsHtml = `
				<div style="padding:10px 12px;border:1px solid var(--swa-color-border);border-radius:8px;background:var(--swa-color-bg);font-size:12px;">
					${summaryInnerHtml}
				</div>
			`;

			const dp = d.deterministic_plan || null;
			const dpActions = (dp?.actions || []).map((act) => `<li>${escHtml(act)}</li>`).join('');
			const detPlanHtml = (dp && (dp.diagnosis || dpActions || dp.cta_html_snippet || dp.faq_schema_snippet)) ? `
				<div style="margin-top:12px;padding:12px;border:1px solid #10b981;border-radius:8px;background:#ecfdf5;font-size:12px;">
					<div style="font-weight:700;color:#065f46;margin-bottom:6px;">Hướng dẫn xử lý đồng bộ theo Nguyên nhân gốc</div>
					${dp.diagnosis ? `<p style="margin:0 0 6px;color:#064e3b;">${escHtml(dp.diagnosis)}</p>` : ''}
					${dpActions ? `<ul style="margin:0 0 8px 18px;color:#064e3b;">${dpActions}</ul>` : ''}
					${dp.cta_html_snippet ? `
						<div style="margin-top:8px;">
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
								<strong>Khối CTA Above-the-fold mẫu (HTML dán đầu bài):</strong>
								<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-top10-cta-html" style="height:24px;padding:0 8px;font-size:11px;">Sao chép</button>
							</div>
							<textarea id="swa-top10-cta-html" rows="5" readonly style="width:100%;font-family:var(--swa-font-mono);font-size:11px;padding:8px;background:#fff;border:1px solid #a7f3d0;border-radius:6px;">${escHtml(dp.cta_html_snippet)}</textarea>
						</div>
					` : ''}
					${dp.faq_schema_snippet ? `
						<div style="margin-top:8px;">
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
								<strong>FAQPage Schema JSON-LD mẫu (dán vào Header/Footer hoặc Rank Math):</strong>
								<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-top10-faq-json" style="height:24px;padding:0 8px;font-size:11px;">Sao chép</button>
							</div>
							<textarea id="swa-top10-faq-json" rows="6" readonly style="width:100%;font-family:var(--swa-font-mono);font-size:11px;padding:8px;background:#fff;border:1px solid #a7f3d0;border-radius:6px;">${escHtml(dp.faq_schema_snippet)}</textarea>
						</div>
					` : ''}
				</div>
			` : '';

			const ilRows = (d.internal_links || []).map((il) => `
				<tr>
					<td style="word-break:break-all;font-family:var(--swa-font-mono);font-size:11.5px;">
						<a href="${escHtml(il.source_url)}" target="_blank" rel="noopener">${escHtml(il.source_path)}</a>
						<div style="font-family:var(--swa-font-sans);color:var(--swa-color-muted);font-size:11px;">${escHtml(il.source_title || '')}</div>
					</td>
					<td>${il.already_linked ? '<span class="swa-pill swa-status-ok">Đã có link</span>' : '<span class="swa-pill swa-status-warn">Chưa trỏ link</span>'}</td>
					<td style="font-size:11.5px;color:#334155;">${escHtml(il.placement || '')}</td>
					<td><code>${escHtml(il.anchor_suggest || '')}</code></td>
				</tr>
			`).join('');

			const ilHeading = (km && !km.aligned && km.recommended_url)
				? `3–5 Bài viết liên quan trên Domain để đặt Internal Link trỏ về trang đích (${escHtml(km.recommended_url)}):`
				: '3–5 Bài viết liên quan trên Domain để đặt Internal Link:';
			const ilHtml = showIl ? `
				<div style="margin-top:12px;">
					<strong style="font-size:12.5px;">${ilHeading}</strong>
					<table class="swa-lp-table" style="margin-top:6px;">
						<thead><tr><th>Trang nguồn đặt link</th><th>Trạng thái</th><th>Vị trí chèn trên trang nguồn</th><th>Anchor text gợi ý</th></tr></thead>
						<tbody>${ilRows || '<tr><td colspan="4">Chưa tìm thấy URL liên quan khác trong danh sách theo dõi.</td></tr>'}</tbody>
					</table>
				</div>
			` : '';

			const ai = d.ai || null;
			const repRows = (ai?.heading_replacements || []).map((hr) => `
				<tr>
					<td><span class="swa-pill">${escHtml(hr.action || 'Sửa')}</span></td>
					<td style="font-size:11.5px;color:#b91c1c;">${escHtml(hr.current_heading || '—')}</td>
					<td style="font-size:11.5px;color:#047857;font-weight:600;">${escHtml(hr.new_heading || '')}</td>
					<td style="font-size:11.5px;color:#475569;">${escHtml(hr.reason || '')}</td>
				</tr>
			`).join('');
			const legacyHeadings = (ai?.suggested_headings || []).map((h) => `<li><strong>${escHtml(h.tag || 'H2')}:</strong> ${escHtml(h.text || '')}</li>`).join('');

			const tailoredActions = (ai?.tailored_actions || []).map((act) => `<li>${escHtml(act)}</li>`).join('');
			const copyBox = (id, label, val) => val ? `
				<div style="margin-top:8px;">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:3px;">
						<strong style="font-size:11.5px;">${escHtml(label)} (${val.length} ký tự):</strong>
						<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="${id}" style="height:22px;padding:0 8px;font-size:11px;">Sao chép</button>
					</div>
					<input id="${id}" type="text" readonly value="${escHtml(val)}" style="width:100%;font-size:12px;padding:6px 8px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;" />
				</div>
			` : '';
			const proposedMetaHtml = (ai?.proposed_title || ai?.proposed_meta || ai?.proposed_h1) ? `
				<div style="margin-bottom:10px;padding:10px 12px;border-radius:8px;background:#fff;border:1px solid #bfdbfe;">
					<div style="font-weight:700;color:#1e40af;font-size:12px;margin-bottom:4px;">Bản đề xuất Copy-Paste (theo Focus Keyword chính thức)</div>
					${copyBox('swa-top10-prop-title', 'SEO Title mới đề xuất', ai.proposed_title || '')}
					${copyBox('swa-top10-prop-meta', 'Meta Description mới đề xuất', ai.proposed_meta || '')}
					${copyBox('swa-top10-prop-h1', 'H1 mới đề xuất', ai.proposed_h1 || '')}
				</div>
			` : '';
			const rootCauseAiHtml = (ai?.issue_focus_diagnosis || tailoredActions) ? `
				<div style="margin-bottom:10px;padding:10px 12px;border-radius:8px;background:#fff;border-left:4px solid #2563eb;font-size:12px;">
					<div style="font-weight:700;color:#1e40af;margin-bottom:4px;">Gợi ý nâng cao từ Gemini AI</div>
					${ai.issue_focus_diagnosis ? `<p style="margin:0 0 6px;">${escHtml(ai.issue_focus_diagnosis)}</p>` : ''}
					${tailoredActions ? `<ul style="margin:0 0 0 18px;">${tailoredActions}</ul>` : ''}
				</div>
			` : '';

			const showHeadingSection = issueType === 'content' || (issueType === 'cannibalization' && (!km || km.aligned));
			const aiHtml = ai ? `
				<div style="margin-top:14px;padding:12px;border:1px solid #2563eb;border-radius:8px;background:#eff6ff;">
					${rootCauseAiHtml}
					${proposedMetaHtml}
					${showHeadingSection && ai.heading_diagnosis ? `<div style="font-weight:700;font-size:12.5px;margin-bottom:6px;color:#1e40af;">Hướng dẫn sửa Heading &amp; Nội dung</div><p style="font-size:12px;margin:0 0 8px;">${escHtml(ai.heading_diagnosis)}</p>` : ''}
					${showHeadingSection && repRows ? `
						<table class="swa-lp-table" style="margin-bottom:10px;background:#fff;">
							<thead><tr><th>Thao tác</th><th>Chỗ cần sửa / Vị trí hiện tại</th><th>Đổi thành / Thêm mới</th><th>Lý do</th></tr></thead>
							<tbody>${repRows}</tbody>
						</table>
					` : (showHeadingSection && legacyHeadings ? `<ul style="margin:0 0 10px 18px;font-size:12px;">${legacyHeadings}</ul>` : '')}
					${showHeadingSection && ai.insert_location ? `<div style="margin-bottom:8px;padding:7px 10px;background:#fff;border-left:3px solid #2563eb;font-size:12px;"><strong>Vị trí dán Section mới:</strong> ${escHtml(ai.insert_location)}</div>` : ''}
					${showHeadingSection && ai.deep_section_html ? `
						<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
							<strong style="font-size:12px;">Section chuyên sâu (HTML dán thẳng vào bài viết):</strong>
							<button type="button" class="swa-btn swa-btn--secondary swa-copy-field-btn" data-target="swa-top10-sec-html" style="height:24px;padding:0 8px;font-size:11px;">Sao chép</button>
						</div>
						<textarea id="swa-top10-sec-html" rows="7" readonly style="width:100%;font-family:var(--swa-font-mono);font-size:11.5px;padding:8px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;">${escHtml(ai.deep_section_html)}</textarea>
					` : ''}
					${(ai.cro_tips || []).length ? `<div style="margin-top:8px;padding:7px 10px;background:#ecfdf5;border-left:3px solid #10b981;font-size:12px;"><strong>Gợi ý tăng chuyển đổi (CRO/SXO):</strong><ul style="margin:4px 0 0 18px;">${ai.cro_tips.map((t) => `<li>${escHtml(t)}</li>`).join('')}</ul></div>` : ''}
					${showIl && (ai.internal_link_tips || []).length ? `<div style="margin-top:8px;font-size:12px;"><strong>Lưu ý đặt Internal Link:</strong><ul style="margin:4px 0 0 18px;">${ai.internal_link_tips.map((t) => `<li>${escHtml(t)}</li>`).join('')}</ul></div>` : ''}
				</div>
			` : `<div style="margin-top:10px;font-size:11.5px;color:var(--swa-color-muted);"><em>Mẹo: Nhập Google Gemini API Key trong Settings nếu muốn AI viết sẵn nội dung chi tiết theo ngữ cảnh bài viết.</em></div>`;

			$('#swa-top10-opt-body').html(kmHtml + headingsHtml + detPlanHtml + aiHtml + ilHtml);
		}).fail(() => {
			$('#swa-top10-opt-body').html(`<p class="swa-delta-down">${swaAdmin.i18n.errorGeneric}</p>`);
		});
	};

	$(document).on('click', '.swa-top10-scan-btn', function () {
		const url = $(this).data('url');
		const query = $(this).data('query') || '';
		const taskTitle = $(this).data('task-title') || '';
		const taskCause = $(this).data('task-cause') || '';
		if (url) runTop10PushAnalyze(url, query, false, taskTitle, taskCause);
	});

	$('#swa-top10-opt-regen').on('click', function () {
		if (currentTop10Url) runTop10PushAnalyze(currentTop10Url, currentTop10Query, true, currentTop10TaskTitle, currentTop10TaskCause);
	});

	$('#swa-export-tech-md-btn').on('click', function () {
		const rep = cachedTechAudit.audit_report;
		if (!rep) return;
		const domain = $('#swa-site-filter option:selected').text().trim();
		let md = `# Site SEO Audit Report — ${domain}\n`;
		md += `- **Audited at:** ${cachedTechAudit.audited_at || ''}\n`;
		md += `- **Overall Score:** ${rep.score}/100 (Grade ${rep.grade})${rep.raw_score !== undefined && rep.raw_score !== rep.score ? ` [Raw: ${rep.raw_score}/100, Capped]` : ''}\n`;
		md += `- **Summary:** ${rep.counts?.pass || 0} Pass · ${rep.counts?.warn || 0} Warn · ${rep.counts?.fail || 0} Fail · ${rep.counts?.['not-measured'] || 0} Not Measured\n`;
		if ((rep.score_caps || []).length) {
			md += `- **Score Caps Applied:** ${rep.score_caps.map((cp) => `${cp.id} (<= ${cp.ceiling}): ${cp.reason}`).join(' | ')}\n`;
		}
		md += `\n## Category Breakdown\n`;
		(rep.categories || []).forEach((c) => {
			const scTxt = c.score === null || c.score === undefined ? 'Not Measured' : `${c.score}/100`;
			md += `- **${c.name} (${c.weight}%):** ${scTxt} (Pass: ${c.pass}, Warn: ${c.warn}, Fail: ${c.fail}, Not Measured: ${c['not-measured'] || 0})\n`;
		});
		md += `\n## Issues Found (Fail & Warn)\n`;
		(rep.rules || []).filter((r) => r.status === 'fail' || r.status === 'warn').forEach((r) => {
			md += `### [${r.status.toUpperCase()}] ${r.title} (\`${r.id}\`)\n`;
			md += `- **Affected URLs:** ${(r.urls || []).join(', ') || 'Site-wide'}\n`;
			md += `- **Fix:** ${r.fix}\n\n`;
		});
		const unmeasured = (rep.rules || []).filter((r) => r.status === 'not-measured');
		if (unmeasured.length) {
			md += `## Unmeasured Checks\n`;
			unmeasured.forEach((r) => {
				md += `- ${r.title} (\`${r.id}\`)\n`;
			});
		}
		navigator.clipboard?.writeText(md);
		const blob = new Blob([md], { type: 'text/markdown;charset=utf-8;' });
		const a = document.createElement('a');
		a.href = URL.createObjectURL(blob);
		a.download = `seo-audit-${domain.toLowerCase().replace(/[^a-z0-9]+/g, '-')}.md`;
		a.click();
		showNotice('Đã copy & tải xuống báo cáo Site SEO Audit (.md)!', 'success');
	});

	// Whole-Site Internal Link Graph Scan (batch 10 URLs/call)
	$('#swa-scan-il-btn').on('click', function () {
		const $btn = $(this);
		const siteId = $('#swa-site-filter').val() || 0;
		$btn.prop('disabled', true).find('span').text('Đang quét Internal Link...');
		$('#swa-il-progress').slideDown(150);
		$('#swa-il-progress-fill').css('width', '5%');
		$('#swa-il-progress-pct').text('0%');
		$('#swa-il-progress-text').text('Đang bắt đầu quét đồ thị Internal Link...');

		const runIlBatch = (offset) => {
			$.post(swaAdmin.ajaxUrl, {
				action: 'swa_scan_internal_links',
				nonce: swaAdmin.nonce,
				site_id: siteId,
				offset
			}).done((res) => {
				if (!res.success) {
					showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
					$btn.prop('disabled', false).find('span').text('Quét Internal Link toàn Site');
					return;
				}
				const d = res.data || {};
				const total = Number(d.total || 0);
				const proc = Number(d.processed || 0);
				const pct = total > 0 ? Math.min(100, Math.round((proc / total) * 100)) : 100;
				$('#swa-il-progress-fill').css('width', `${pct}%`);
				$('#swa-il-progress-pct').text(`${pct}%`);
				$('#swa-il-progress-text').text(`Đã quét ${proc}/${total} URL...`);

				if (!d.done && proc < total) {
					runIlBatch(proc);
				} else {
					const created = d.plan?.created || 0;
					showNotice(`Đã quét xong ${total} URL và tạo ${created} nhiệm vụ Internal Linking cụ thể vào Action Plan!`, 'success');
					$btn.prop('disabled', false).find('span').text('Quét Internal Link toàn Site');
					setTimeout(() => $('#swa-il-progress').slideUp(200), 1500);
					loadDashboard();
				}
			}).fail((xhr) => {
				const msg = xhr?.status === 403
					? 'Phiên đăng nhập hoặc Nonce đã hết hạn (403). Vui lòng tải lại trang (F5) rồi thử lại.'
					: (xhr?.status === 503 || xhr?.status === 504
						? 'Server phản hồi chậm (503/504). Vui lòng bấm quét lại.'
						: swaAdmin.i18n.errorGeneric);
				showNotice(msg, 'error');
				$btn.prop('disabled', false).find('span').text('Quét Internal Link toàn Site');
			});
		};

		runIlBatch(0);
	});

	let cachedDashboardData = null;
	let cachedConversionBreakdown = [];
	let cachedCtaPageEvents = [];
	let cachedTopConverting = [];

	$(document).on('click', '#swa-conv-kpi-card', function () {
		let bodyHtml = '';
		if (cachedConversionBreakdown.length) {
			const rowsHtml = cachedConversionBreakdown.map((r) => `
				<tr>
					<td><strong>${escHtml(r.page_path)}</strong></td>
					<td><span class="swa-pill" style="padding:2px 8px;font-size:11px;background:#ecfdf5;color:#065f46;">${escHtml(r.event_name)}</span></td>
					<td class="is-num"><strong>${fmtNum(r.key_events)}</strong></td>
					<td class="is-num">${fmtNum(r.event_count)}</td>
					<td class="is-num">$${fmtNum(r.revenue)}</td>
				</tr>
			`).join('');
			bodyHtml = `
				<div class="swa-table-responsive" style="max-height:420px;overflow:auto;">
					<table class="swa-lp-table">
						<thead>
							<tr>
								<th>Trang (URL)</th>
								<th>Sự kiện GA4 (Event)</th>
								<th class="is-num">Chuyển đổi</th>
								<th class="is-num">Số lần kích hoạt</th>
								<th class="is-num">Doanh thu</th>
							</tr>
						</thead>
						<tbody>${rowsHtml}</tbody>
					</table>
				</div>
			`;
		} else if (cachedTopConverting.length) {
			const fbRows = cachedTopConverting.map((r) => `
				<tr>
					<td><strong>${escHtml(r.path || r.url)}</strong></td>
					<td><span style="color:#64748b;font-size:12px;">Chưa tách theo Event (hãy bấm Đồng bộ ngay)</span></td>
					<td class="is-num"><strong>${fmtNum(r.key_events)}</strong></td>
					<td class="is-num">$${fmtNum(r.revenue)}</td>
				</tr>
			`).join('');
			bodyHtml = `
				<p class="swa-subtitle" style="margin-bottom:10px;">Hãy bấm <strong>Đồng bộ ngay</strong> để GA4 tải thêm tên từng Event tương ứng trên mỗi trang.</p>
				<div class="swa-table-responsive" style="max-height:420px;overflow:auto;">
					<table class="swa-lp-table">
						<thead>
							<tr>
								<th>Trang (URL)</th>
								<th>Sự kiện GA4 (Event)</th>
								<th class="is-num">Chuyển đổi</th>
								<th class="is-num">Doanh thu</th>
							</tr>
						</thead>
						<tbody>${fbRows}</tbody>
					</table>
				</div>
			`;
		} else {
			bodyHtml = '<p>Chưa ghi nhận lượt chuyển đổi (Key Events) hoặc doanh thu nào từ Organic Search trong kỳ này.</p>';
		}
		$('#swa-conv-modal-body').html(bodyHtml);
		$('#swa-conv-modal').fadeIn(140);
	});

	const csvEscape = (v) => {
		const s = String(v ?? '').replace(/\r?\n/g, ' ');
		return /[",]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
	};

	const fmtExecDelta = (pct, diffVal = null, unit = '') => {
		const p = Number(pct || 0);
		const sign = p > 0 ? '+' : '';
		const absTxt = diffVal !== null ? ` (${diffVal > 0 ? '+' : ''}${fmtNum(diffVal)}${unit ? ' ' + unit : ''})` : '';
		return `${sign}${p}%${absTxt}`;
	};

	const openExecutivePdfReport = () => {
		if (!cachedDashboardData) {
			showNotice('Vui lòng đợi dữ liệu tải xong trước khi xuất báo cáo.', 'error');
			return;
		}
		const d = cachedDashboardData;
		const k = d.kpis || {};
		const del = d.deltas || {};
		const p = d.prev_kpis || {};
		const domainName = $('#swa-site-filter option:selected').text().trim() || 'Website';
		const periodTxt = d.period ? `${d.period.start} → ${d.period.end}` : '';
		const genAt = new Date().toLocaleString('vi-VN');
		const diff = (key) => Number(k[key] || 0) - Number(p[key] || 0);

		const pages = Array.isArray(d.landing_pages) ? [...d.landing_pages] : [];
		const topPages = [...pages].sort((a, b) => Number(b.curr_clicks || 0) - Number(a.curr_clicks || 0)).slice(0, 10);
		const inTop10 = pages.filter((r) => Number(r.curr_position || 0) > 0 && Number(r.curr_position || 0) <= 10).length;
		const droppedTop10 = pages.filter((r) => Number(r.prev_position || 0) > 0 && Number(r.prev_position || 0) <= 10 && Number(r.curr_position || 0) > 10).length;

		const actions = Array.isArray(d.actions) ? d.actions : [];
		const doneCount = actions.filter((a) => a.status === 'done' || a.status === 'closed').length;
		const progCount = actions.filter((a) => a.status === 'in_progress').length;
		const reworkCount = actions.filter((a) => a.status === 'rework').length;
		const todoCount = actions.filter((a) => a.status === 'todo' || a.status === 'rework').length;
		const topActions = actions.filter((a) => a.status !== 'done' && a.status !== 'closed' && (a.priority === 'P1' || a.priority === 'P2')).slice(0, 10);

		const pf = d.post_fix_report || {};
		const pfItems = Array.isArray(pf.items) ? pf.items.slice(0, 8) : [];

		const aiRef = Array.isArray(d.ai_referral) ? d.ai_referral : [];
		const aiSessions = aiRef.reduce((s, r) => s + Number(r.sessions || 0), 0);
		const geoVis = d.geo_visibility || {};

		const summaryBullets = [
			`<strong>Lưu lượng tìm kiếm (GSC):</strong> Đạt <b>${fmtNum(k.clicks)}</b> lượt nhấp (${fmtExecDelta(del.clicks, diff('clicks'), 'lượt nhấp')}) và <b>${fmtNum(k.impressions)}</b> lượt hiển thị (${fmtExecDelta(del.impressions)}) với vị trí trung bình <b>${k.position || '—'}</b>.`,
			`<strong>Hiệu quả kinh doanh (GA4):</strong> Ghi nhận <b>${fmtNum(k.sessions)}</b> phiên tự nhiên (${fmtExecDelta(del.sessions, diff('sessions'))}), tỷ lệ tương tác <b>${k.engagement_rate || 0}%</b> và <b>${fmtNum(k.key_events)}</b> lượt chuyển đổi.`,
			`<strong>Độ phủ Top 10 Google:</strong> Hiện có <b>${inTop10}</b> URL nằm trong Top 10 (${droppedTop10 > 0 ? `có ${droppedTop10} URL vừa rớt khỏi Top 10 cần ưu tiên kéo lại` : 'chưa ghi nhận URL nào rớt Top 10'}).`,
			`<strong>Tiến độ Kế hoạch Hành động SEO:</strong> Đã hoàn thành <b>${doneCount}</b> nhiệm vụ, đang triển khai <b>${progCount}</b> nhiệm vụ và còn <b>${todoCount}</b> nhiệm vụ cần xử lý${pf.improved ? ` (<b>${pf.improved}</b> nhiệm vụ sau xử lý đã ghi nhận cải thiện thực tế)` : ''}.`
		];

		const kpiHtml = [
			['Lượt nhấp GSC', fmtNum(k.clicks), fmtExecDelta(del.clicks, diff('clicks'))],
			['Lượt hiển thị GSC', fmtNum(k.impressions), fmtExecDelta(del.impressions, diff('impressions'))],
			['CTR Trung bình', `${k.ctr || 0}%`, fmtExecDelta(del.ctr)],
			['Vị trí Trung bình', k.position > 0 ? k.position : '—', fmtExecDelta(del.position)],
			['Phiên tự nhiên (GA4)', fmtNum(k.sessions), fmtExecDelta(del.sessions, diff('sessions'))],
			['Phiên tương tác', fmtNum(k.engaged_sessions), fmtExecDelta(del.engaged, diff('engaged_sessions'))],
			['Tỷ lệ tương tác', `${k.engagement_rate || 0}%`, fmtExecDelta(del.engagement_rate)],
			['Chuyển đổi / Doanh thu', `${fmtNum(k.key_events)} / $${fmtNum(k.revenue)}`, fmtExecDelta(del.key_events)]
		].map(([lbl, val, dlt]) => `<div class="kpi"><div class="kpi-lbl">${escHtml(lbl)}</div><div class="kpi-val">${escHtml(val)}</div><div class="kpi-dlt">${escHtml(dlt)} so với kỳ trước</div></div>`).join('');

		const pagesRows = topPages.map((r) => `<tr>
			<td>${escHtml(r.path || r.url)}</td>
			<td><span class="badge">${escHtml(r.group_code || '—')}</span></td>
			<td class="num">${fmtNum(r.curr_clicks)}</td>
			<td class="num">${fmtNum(r.curr_impressions)}</td>
			<td class="num">${Number(r.curr_position || 0).toFixed(1)}</td>
			<td class="num">${fmtNum(r.curr_sessions)}</td>
			<td class="num">${fmtNum(r.curr_key_events)}</td>
		</tr>`).join('') || '<tr><td colspan="7">Chưa có dữ liệu Landing Page.</td></tr>';

		const pfRows = pfItems.map((it) => {
			const isObs = it.is_observing !== undefined
				? Boolean(it.is_observing)
				: (it.days_since !== undefined && it.days_since !== null && Number(it.days_since) < Number(it.observation_days || 7));
			return `<tr>
			<td>${escHtml(it.title)}</td>
			<td>${escHtml(it.target_url || it.url || '')}</td>
			<td>${escHtml(it.summary)}</td>
			<td><strong>${isObs ? 'Đang chờ dữ liệu' : (it.verdict === 'improved' ? 'Đạt / Cải thiện' : (it.verdict === 'declined' ? 'Cần kiểm tra lại' : 'Đang theo dõi'))}</strong></td>
		</tr>`;
		}).join('');

		const actRows = topActions.map((a) => `<tr>
			<td><strong>${escHtml(a.priority)}</strong></td>
			<td>${escHtml(a.title)}</td>
			<td>${escHtml(a.target_url || 'Toàn site')}</td>
			<td>${escHtml(a.expected_kpi || '')}</td>
			<td>${a.status === 'rework' ? 'Cần làm lại' : (a.status === 'in_progress' ? 'Đang triển khai' : 'Cần làm')}</td>
		</tr>`).join('') || '<tr><td colspan="5">Không còn task P1/P2 tồn đọng.</td></tr>';

		const html = `<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Báo cáo SEO Executive - ${escHtml(domainName)}</title>
		<style>
			body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#0f172a;margin:0;padding:24px;background:#f8fafc;font-size:13px;line-height:1.5}
			.sheet{max-width:980px;margin:0 auto;background:#fff;padding:28px 32px;border-radius:10px;box-shadow:0 2px 12px rgba(15,23,42,.08)}
			.topbar{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #e2e8f0;padding-bottom:14px;margin-bottom:18px}
			.title{font-size:20px;font-weight:700;margin:0 0 4px}
			.meta{color:#475569;font-size:12px}
			.print-btn{background:#2563eb;color:#fff;border:0;padding:9px 16px;border-radius:6px;font-weight:600;cursor:pointer}
			h2{font-size:14px;text-transform:uppercase;letter-spacing:.4px;color:#1e293b;margin:20px 0 10px;border-left:3px solid #2563eb;padding-left:8px}
			.summary{background:#f1f5f9;border-radius:8px;padding:12px 16px;margin:0}
			.summary li{margin:4px 0}
			.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
			.kpi{border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;background:#fff}
			.kpi-lbl{font-size:11px;color:#64748b;font-weight:600}
			.kpi-val{font-size:18px;font-weight:700;margin:2px 0}
			.kpi-dlt{font-size:11px;color:#334155}
			table{width:100%;border-collapse:collapse;font-size:12px;margin-top:6px}
			th,td{border:1px solid #e2e8f0;padding:7px 8px;text-align:left;vertical-align:top}
			th{background:#f8fafc;font-weight:600;color:#334155}
			td.num,th.num{text-align:right}
			.badge{display:inline-block;padding:1px 7px;border-radius:99px;background:#e0f2fe;color:#0369a1;font-weight:700;font-size:11px}
			@media print{body{background:#fff;padding:0}.sheet{box-shadow:none;padding:0}.no-print{display:none!important}h2{page-break-after:avoid}tr{page-break-inside:avoid}}
		</style></head><body><div class="sheet">
			<div class="topbar">
				<div><h1 class="title">BÁO CÁO HIỆU SUẤT SEO & CHUYỂN ĐỔI — ${escHtml(domainName)}</h1>
				<div class="meta">Kỳ báo cáo: <strong>${escHtml(periodTxt)}</strong> · Xuất lúc: ${escHtml(genAt)}</div></div>
				<button class="print-btn no-print" onclick="window.print()">In / Lưu PDF</button>
			</div>
			<h2>1. Tóm tắt Điều hành</h2>
			<ul class="summary">${summaryBullets.map((b) => `<li>${b}</li>`).join('')}</ul>
			<h2>2. Chỉ số Hiệu suất Tổng quan (GSC & GA4)</h2>
			<div class="kpis">${kpiHtml}</div>
			<h2>3. Top 10 Trang đích Hiệu quả nhất</h2>
			<table><thead><tr><th>URL</th><th>Nhóm</th><th class="num">Lượt nhấp</th><th class="num">Hiển thị</th><th class="num">Vị trí</th><th class="num">Phiên tự nhiên</th><th class="num">Chuyển đổi</th></tr></thead><tbody>${pagesRows}</tbody></table>
			${pfItems.length ? `<h2>4. Kết quả các hạng mục SEO đã hoàn thành (Baseline → Actual)</h2><table><thead><tr><th>Hạng mục</th><th>URL</th><th>Biến động đo lường</th><th>Đánh giá</th></tr></thead><tbody>${pfRows}</tbody></table>` : ''}
			<h2>${pfItems.length ? '5' : '4'}. Kế hoạch ưu tiên đang triển khai (Top P1–P2)</h2>
			<table><thead><tr><th>Ưu tiên</th><th>Vấn đề / Hạng mục</th><th>URL</th><th>KPI kỳ vọng</th><th>Trạng thái</th></tr></thead><tbody>${actRows}</tbody></table>
			${(aiSessions > 0 || geoVis.visibility_rate !== undefined) ? `<h2>${pfItems.length ? '6' : '5'}. Tổng quan AI Search & GEO</h2><p>AI Referral Sessions (ChatGPT / Perplexity / Gemini): <strong>${fmtNum(aiSessions)}</strong>${geoVis.visibility_rate !== undefined ? ` · Tỷ lệ thương hiệu xuất hiện trên AI: <strong>${escHtml(geoVis.visibility_rate)}%</strong>` : ''}.</p>` : ''}
		</div></body></html>`;

		const win = window.open('', '_blank', 'width=1080,height=820');
		if (!win) {
			showNotice('Trình duyệt đang chặn pop-up. Vui lòng cho phép pop-up để xem & lưu báo cáo PDF.', 'error');
			return;
		}
		win.document.open();
		win.document.write(html);
		win.document.close();
	};

	const downloadExecutiveCsv = () => {
		if (!cachedDashboardData) {
			showNotice('Vui lòng đợi dữ liệu tải xong trước khi xuất CSV.', 'error');
			return;
		}
		const d = cachedDashboardData;
		const k = d.kpis || {};
		const del = d.deltas || {};
		const domainName = ($('#swa-site-filter option:selected').text().trim() || 'website').replace(/[^a-zA-Z0-9.-]+/g, '_');
		const periodTxt = d.period ? `${d.period.start}_to_${d.period.end}` : '28d';

		const lines = [];
		lines.push(['BAO CAO TONG HOP SEO & CHUYEN DOI', domainName, periodTxt].map(csvEscape).join(','));
		lines.push('');
		lines.push(['1. CHI SO TONG QUAN', 'Gia tri', 'Thay doi so ky truoc (%)'].map(csvEscape).join(','));
		[
			['Luot nhap GSC', k.clicks || 0, del.clicks || 0],
			['Luot hien thi GSC', k.impressions || 0, del.impressions || 0],
			['CTR GSC (%)', k.ctr || 0, del.ctr || 0],
			['Vi tri TB', k.position || 0, del.position || 0],
			['Phien tu nhien (GA4)', k.sessions || 0, del.sessions || 0],
			['Phien tuong tac', k.engaged_sessions || 0, del.engaged || 0],
			['Ty le tuong tac (%)', k.engagement_rate || 0, del.engagement_rate || 0],
			['Chuyen doi (Key Events)', k.key_events || 0, del.key_events || 0],
			['Doanh thu ($)', k.revenue || 0, del.revenue || 0]
		].forEach((r) => lines.push(r.map(csvEscape).join(',')));

		lines.push('');
		lines.push(['2. TRANG DICH (NHOM A-E)', 'Nhom', 'Tu khoa chinh', 'Luot nhap', 'Hien thi', 'CTR (%)', 'Vi tri', 'Phien tu nhien', 'Chuyen doi'].map(csvEscape).join(','));
		(d.landing_pages || []).forEach((r) => {
			lines.push([r.url || r.path, r.group_code || '', r.primary_keyword || '', r.curr_clicks || 0, r.curr_impressions || 0, r.curr_ctr || 0, r.curr_position || 0, r.curr_sessions || 0, r.curr_key_events || 0].map(csvEscape).join(','));
		});

		lines.push('');
		lines.push(['3. KE HOACH HANH DONG SEO (P1-P4)', 'Trang thai', 'Hang muc', 'URL', 'Tu khoa', 'Nguyen nhan', 'Giai phap', 'KPI ky vong'].map(csvEscape).join(','));
		(d.actions || []).forEach((a) => {
			lines.push([a.priority, a.status, a.title, a.target_url || '', a.target_query || '', a.cause || '', a.solution || '', a.expected_kpi || ''].map(csvEscape).join(','));
		});

		const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
		const url = URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = url;
		a.download = `seo-report-${domainName}-${periodTxt}.csv`;
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	};

	$(document).on('click', '#swa-export-exec-pdf-btn', openExecutivePdfReport);
	$(document).on('click', '#swa-export-exec-csv-btn', downloadExecutiveCsv);

	// Tab 10: AI Blog Writer & Auto-Publisher
	let blogHtmlMode = false;
	const updateBlogCounters = () => {
		const stLen = ($('#swa-blog-seo-title').val() || '').length;
		const mdLen = ($('#swa-blog-meta-desc').val() || '').length;
		$('#swa-blog-seo-title-len').text(`${stLen}/60`).css('color', stLen > 60 ? '#dc2626' : '#059669');
		$('#swa-blog-meta-desc-len').text(`${mdLen}/160`).css('color', mdLen > 160 ? '#dc2626' : '#059669');

		const rawHtml = blogHtmlMode ? ($('#swa-blog-html').val() || '') : ($('#swa-blog-preview').html() || '');
		const plain = $('<div>').html(rawHtml).text().trim();
		const words = plain ? plain.split(/\s+/).length : 0;
		$('#swa-blog-word-count').text(`Độ dài hiện tại: ${fmtNum(words)} từ`);
	};

	$(document).on('input', '#swa-blog-seo-title, #swa-blog-meta-desc, #swa-blog-html, #swa-blog-preview', updateBlogCounters);

	$(document).on('click', '#swa-blog-toggle-mode', function () {
		blogHtmlMode = !blogHtmlMode;
		if (blogHtmlMode) {
			$('#swa-blog-html').val($('#swa-blog-preview').html()).show();
			$('#swa-blog-preview').hide();
			$(this).find('span').text('Chế độ Xem trước');
		} else {
			$('#swa-blog-preview').html($('#swa-blog-html').val()).show();
			$('#swa-blog-html').hide();
			$(this).find('span').text('Chế độ HTML');
		}
		updateBlogCounters();
	});

	$(document).on('click', '#swa-blog-gen-btn', function () {
		const fk = ($('#swa-blog-fk').val() || '').trim();
		if (!fk) {
			showNotice('Vui lòng nhập Focus Keyword trước khi tạo bài.', 'error');
			return;
		}
		const $btn = $(this);
		$btn.prop('disabled', true).find('span').text('Đang phân tích SERP & viết bài...');
		$('#swa-blog-gen-status').text('Bước 1: Search Internet phân tích SERP, Search Intent & nhu cầu khách hàng → Bước 2: Viết bài chuẩn Outline (15–30 giây)...');
		$('#swa-blog-publish-result').hide();
		$('#swa-blog-brief-box').hide();

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_generate_blog_ai',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			focus_keyword: fk,
			language: 'en',
			blog_type: $('#swa-blog-type').val() || '',
			length: $('#swa-blog-length').val() || 'medium',
			tone: $('#swa-blog-tone').val() || '',
			extra_notes: ($('#swa-blog-notes').val() || '').trim()
		}).done((res) => {
			$btn.prop('disabled', false).find('span').text('Tạo bài bằng Gemini AI');
			if (!res.success) {
				$('#swa-blog-gen-status').text('');
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
				return;
			}
			const d = res.data || {};
			const b = d.brief || {};
			if (b && (b.search_intent || (b.winning_outline && b.winning_outline.length))) {
				const blogTypeLabels = {
					destination_guide: 'Hướng dẫn Điểm đến',
					ticket_price: 'Giá vé Địa điểm',
					food_guide: 'Cẩm nang Ẩm thực',
					event_guide: 'Lễ hội & Sự kiện',
					weather_guide: 'Thời tiết & Mùa đi',
					activities_guide: 'Hoạt động & Lịch trình',
					cruise_port_guide: 'Cruise Port Guide & Shore Excursions',
					transportation_guide: 'Travel Transportation Guide',
					marine_activities_guide: 'Marine & Ocean Activities Guide'
				};
				const typeVi = blogTypeLabels[b.blog_type] || 'Hướng dẫn Điểm đến';
				const needsHtml = Array.isArray(b.reader_needs) && b.reader_needs.length ? b.reader_needs.map((n) => `<li>${escHtml(n)}</li>`).join('') : '';
				const gapsHtml = Array.isArray(b.serp_gaps) && b.serp_gaps.length ? b.serp_gaps.map((g) => `<li>${escHtml(g)}</li>`).join('') : '';
				const factsHtml = Array.isArray(b.verified_facts) && b.verified_facts.length ? b.verified_facts.map((f) => `<li>${escHtml(f)}</li>`).join('') : '';
				const eeatHtml = Array.isArray(b.eeat_signals) && b.eeat_signals.length ? b.eeat_signals.map((e) => `<li>${escHtml(e)}</li>`).join('') : '';
				const secKwHtml = Array.isArray(b.secondary_keywords) && b.secondary_keywords.length
					? b.secondary_keywords.map((k) => `<span style="display:inline-block;padding:2px 8px;margin:2px 4px 2px 0;background:#e0f2fe;color:#0369a1;border-radius:999px;font-size:11.5px;font-weight:500;">${escHtml(k)}</span>`).join('')
					: '';
				const semKwHtml = Array.isArray(b.semantic_terms) && b.semantic_terms.length
					? b.semantic_terms.map((k) => `<span style="display:inline-block;padding:2px 8px;margin:2px 4px 2px 0;background:#f1f5f9;color:#334155;border-radius:999px;font-size:11.5px;">${escHtml(k)}</span>`).join('')
					: '';

				const outHtml = Array.isArray(b.winning_outline) && b.winning_outline.length
					? b.winning_outline.map((o) => {
						if (o && typeof o === 'object') {
							const fsBadge = o.fs_target ? '<span style="display:inline-block;padding:1px 6px;margin-left:6px;background:#dcfce7;color:#166534;border-radius:4px;font-size:11px;font-weight:600;">GEO / FS</span>' : '';
							const fmtBadge = o.format ? `<span style="display:inline-block;padding:1px 6px;margin-left:6px;background:#eef2ff;color:#3730a3;border-radius:4px;font-size:11px;">${escHtml(o.format)}</span>` : '';
							const purpose = o.purpose_vi ? `<div style="color:#334155;margin-top:2px;">${escHtml(o.purpose_vi)}</div>` : '';
							const kwNote = o.keyword_note ? `<div style="color:#64748b;font-size:11.5px;margin-top:2px;"><em>Từ khóa:</em> ${escHtml(o.keyword_note)}</div>` : '';
							return `<li style="margin-bottom:8px;padding:8px 10px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;">
								<div style="font-weight:600;color:#0f172a;">${escHtml(o.h2 || '')}${fmtBadge}${fsBadge}</div>
								${purpose}${kwNote}
							</li>`;
						}
						return `<li style="margin-bottom:4px;">${escHtml(o)}</li>`;
					}).join('')
					: '';

				const ilHtml = Array.isArray(b.internal_links) && b.internal_links.length
					? b.internal_links.map((il) => `<li><code style="font-size:11.5px;">${escHtml(il.url || '')}</code>${il.anchor ? ` — <strong>${escHtml(il.anchor)}</strong>` : ''}${il.reason ? ` (${escHtml(il.reason)})` : ''}</li>`).join('')
					: '<li style="color:#64748b;">Chưa có URL nội bộ phù hợp trong danh sách theo dõi — cần bổ sung thủ công.</li>';
				const faqHtml = Array.isArray(b.faq_topics) && b.faq_topics.length
					? b.faq_topics.map((q) => `<li>${escHtml(q)}</li>`).join('')
					: '';
				const qfHtml = Array.isArray(b.quick_facts_keys) && b.quick_facts_keys.length
					? b.quick_facts_keys.map((k) => `<span style="display:inline-block;padding:2px 8px;margin:2px 4px 2px 0;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:999px;font-size:11px;font-weight:500;">${escHtml(k)}</span>`).join('')
					: '';
				const metaBriefBits = [];
				if (b.h1_suggestion) metaBriefBits.push(`<strong>H1 gợi ý:</strong> ${escHtml(b.h1_suggestion)}`);
				if (b.slug_suggestion) metaBriefBits.push(`<strong>Slug:</strong> <code>/${escHtml(b.slug_suggestion)}</code>`);
				if (b.target_word_count) metaBriefBits.push(`<strong>Độ dài mục tiêu:</strong> ${escHtml(b.target_word_count)}`);

				$('#swa-blog-brief-box').html(`
					<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px;">
						<span style="font-weight:700;color:#0f172a;font-size:13.5px;">Phân tích SEO &amp; Dàn ý · Loại bài: ${escHtml(typeVi)}</span>
						${b.serp_format ? `<span style="padding:2px 8px;background:#f1f5f9;color:#1e293b;border:1px solid #cbd5e1;border-radius:999px;font-size:11.5px;font-weight:500;">${escHtml(b.serp_format)}</span>` : ''}
					</div>
					${metaBriefBits.length ? `<div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:6px;padding:6px 10px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;font-size:12px;">${metaBriefBits.join('')}</div>` : ''}
					${qfHtml ? `<div style="margin-bottom:6px;"><strong>Quick Facts bắt buộc (5 mục):</strong> ${qfHtml}</div>` : ''}
					${b.search_intent ? `<div style="margin-bottom:4px;"><strong>Ý định tìm kiếm:</strong> ${escHtml(b.search_intent)}</div>` : ''}
					${b.information_gain ? `<div style="margin-bottom:8px;"><strong>Điểm khác biệt giá trị (Information Gain):</strong> ${escHtml(b.information_gain)}</div>` : ''}
					${(secKwHtml || semKwHtml) ? `<div style="margin-bottom:10px;">
						${secKwHtml ? `<div style="margin-bottom:4px;"><strong>Từ khóa phụ (Secondary):</strong> ${secKwHtml}</div>` : ''}
						${semKwHtml ? `<div><strong>Từ khóa ngữ nghĩa (Semantic):</strong> ${semKwHtml}</div>` : ''}
					</div>` : ''}
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-bottom:12px;">
						${needsHtml ? `<div><strong>Nhu cầu khách hàng muốn biết:</strong><ul style="margin:4px 0 0 16px;">${needsHtml}</ul></div>` : ''}
						${gapsHtml ? `<div><strong>Khoảng trống đối thủ SERP (Topic / Depth / Quality):</strong><ul style="margin:4px 0 0 16px;">${gapsHtml}</ul></div>` : ''}
						${(factsHtml || eeatHtml) ? `<div>
							${factsHtml ? `<strong>Dữ kiện xác minh từ Search:</strong><ul style="margin:4px 0 6px 16px;">${factsHtml}</ul>` : ''}
							${eeatHtml ? `<strong>Tín hiệu E-E-A-T cần có:</strong><ul style="margin:4px 0 0 16px;">${eeatHtml}</ul>` : ''}
						</div>` : ''}
					</div>
					${outHtml ? `<div style="margin-bottom:10px;"><strong>Dàn ý đề xuất (Winning Outline):</strong><ul style="list-style:none;margin:6px 0 0 0;padding:0;">${outHtml}</ul></div>` : ''}
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
						<div><strong>Kế hoạch Internal Link thực tế:</strong><ul style="margin:4px 0 0 16px;">${ilHtml}</ul></div>
						${faqHtml ? `<div><strong>5 câu hỏi FAQ đề xuất:</strong><ul style="margin:4px 0 0 16px;">${faqHtml}</ul></div>` : ''}
					</div>
				`).show();
			}
			$('#swa-blog-title').val(d.title || '');
			$('#swa-blog-slug').val(d.slug || '');
			$('#swa-blog-seo-title').val(d.seo_title || '');
			$('#swa-blog-meta-desc').val(d.meta_description || '');
			$('#swa-blog-excerpt').val(d.excerpt || '');
			$('#swa-blog-preview').html(d.content_html || '');
			$('#swa-blog-html').val(d.content_html || '');
			blogHtmlMode = false;
			$('#swa-blog-preview').show();
			$('#swa-blog-html').hide();
			$('#swa-blog-toggle-mode span').text('Chế độ HTML');
			$('#swa-blog-editor-card').slideDown(180);
			$('#swa-blog-gen-status').text('Đã tạo xong bản nháp! Bạn có thể chỉnh sửa trước khi lưu nháp hoặc đăng ngay.');
			updateBlogCounters();
		}).fail(() => {
			$btn.prop('disabled', false).find('span').text('Tạo bài bằng Gemini AI');
			$('#swa-blog-gen-status').text('');
			showNotice(swaAdmin.i18n.errorGeneric, 'error');
		});
	});

	const submitBlogPost = (status) => {
		const contentHtml = blogHtmlMode ? ($('#swa-blog-html').val() || '') : ($('#swa-blog-preview').html() || '');
		const $draftBtn = $('#swa-blog-draft-btn');
		const $pubBtn = $('#swa-blog-publish-btn');
		$draftBtn.prop('disabled', true);
		$pubBtn.prop('disabled', true);
		const $activeBtn = status === 'publish' ? $pubBtn : $draftBtn;
		const origTxt = $activeBtn.find('span').text();
		$activeBtn.find('span').text(status === 'publish' ? 'Đang đăng bài...' : 'Đang lưu nháp...');

		$.post(swaAdmin.ajaxUrl, {
			action: 'swa_publish_blog_post',
			nonce: swaAdmin.nonce,
			site_id: $('#swa-site-filter').val() || 0,
			focus_keyword: ($('#swa-blog-fk').val() || '').trim(),
			title: ($('#swa-blog-title').val() || '').trim(),
			slug: ($('#swa-blog-slug').val() || '').trim(),
			seo_title: ($('#swa-blog-seo-title').val() || '').trim(),
			meta_description: ($('#swa-blog-meta-desc').val() || '').trim(),
			excerpt: ($('#swa-blog-excerpt').val() || '').trim(),
			content_html: contentHtml,
			status
		}).done((res) => {
			$draftBtn.prop('disabled', false);
			$pubBtn.prop('disabled', false);
			$activeBtn.find('span').text(origTxt);
			if (!res.success) {
				showNotice(res.data?.message || swaAdmin.i18n.errorGeneric, 'error');
				return;
			}
			const r = res.data || {};
			const viewBtn = r.view_url ? `<a href="${escHtml(r.view_url)}" target="_blank" class="swa-btn swa-btn--secondary" style="height:28px;margin-left:8px;text-decoration:none;">Xem bài viết</a>` : '';
			const editBtn = r.edit_url ? `<a href="${escHtml(r.edit_url)}" target="_blank" class="swa-btn swa-btn--primary" style="height:28px;margin-left:6px;text-decoration:none;">Sửa trong WP-Admin</a>` : '';
			$('#swa-blog-publish-result').html(`<strong>${escHtml(r.message || 'Thành công!')}</strong>${viewBtn}${editBtn}`).slideDown(150);
			showNotice(r.message || 'Đã xử lý bài viết thành công!', 'success');
		}).fail(() => {
			$draftBtn.prop('disabled', false);
			$pubBtn.prop('disabled', false);
			$activeBtn.find('span').text(origTxt);
			showNotice(swaAdmin.i18n.errorGeneric, 'error');
		});
	};

	$(document).on('click', '#swa-blog-draft-btn', () => submitBlogPost('draft'));
	$(document).on('click', '#swa-blog-publish-btn', () => submitBlogPost('publish'));

	$(document).ready(loadDashboard);
})(jQuery);
