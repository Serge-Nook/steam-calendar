(function () {
	'use strict';

	var cfg = window.nookscConfig || {};
	var i18n = cfg.i18n || {};

	// Inline SVG icons (crisp at any DPI, zero external dependencies).
	var SVG_DECK =
		'<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' +
		'<path d="M5.5 5C3.02 5 1 7.02 1 9.5v5C1 16.98 3.02 19 5.5 19h13c2.48 0 4.5-2.02 4.5-4.5v-5C23 7.02 20.98 5 18.5 5h-13zm1.5 2.5h10v9H7v-9zM4.2 10.5a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4zm15.6 0a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4z"/>' +
		'</svg>';

	var SVG_GAMEPAD =
		'<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' +
		'<path d="M6.5 6C3.46 6 1 8.46 1 11.5c0 2.66 1.72 5.5 3.8 5.5 1.15 0 2.02-.67 2.86-1.5.54-.53 1.07-.75 1.84-.75h5c.77 0 1.3.22 1.84.75.84.83 1.71 1.5 2.86 1.5 2.08 0 3.8-2.84 3.8-5.5C23 8.46 20.54 6 17.5 6h-11zM7 9h1.5v1.5H10V12H8.5v1.5H7V12H5.5v-1.5H7V9zm9.5.5a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm2 2a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>' +
		'</svg>';

	function t(key, fallback) {
		return Object.prototype.hasOwnProperty.call(i18n, key) ? i18n[key] : fallback;
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function pad2(n) {
		return n < 10 ? '0' + n : String(n);
	}

	function getDeckBadge(status) {
		var meta = {
			verified: { symbol: '✓', label: t('deckVerified', 'Steam Deck: Verified') },
			playable: { symbol: 'i', label: t('deckPlayable', 'Steam Deck: Playable') },
			unsupported: { symbol: '×', label: t('deckUnsupported', 'Steam Deck: Unsupported') },
			unknown: { symbol: '?', label: t('deckUnknown', 'Steam Deck: Unknown') }
		};
		var info = meta[status] || meta.unknown;
		return (
			'<span class="nooksc-badge nooksc-badge--deck-' + escapeHtml(status || 'unknown') + '" title="' + escapeHtml(info.label) + '" aria-label="' + escapeHtml(info.label) + '">' +
			SVG_DECK +
			'<span>' + info.symbol + '</span>' +
			'</span>'
		);
	}

	function getGamepadBadge(status) {
		var labels = {
			full: t('gamepadFull', 'Full controller support'),
			partial: t('gamepadPartial', 'Partial controller support'),
			none: t('gamepadNone', 'No controller support listed')
		};
		var label = labels[status] || labels.none;
		return (
			'<span class="nooksc-badge nooksc-badge--gamepad-' + escapeHtml(status || 'none') + '" title="' + escapeHtml(label) + '" aria-label="' + escapeHtml(label) + '">' +
			SVG_GAMEPAD +
			'</span>'
		);
	}

	function getRussianBadge(status) {
		var labels = {
			full_audio: t('ruAudio', 'Russian: interface, subtitles & full audio'),
			interface: t('ruInterface', 'Russian: interface / subtitles'),
			none: t('ruNone', 'Russian language not listed')
		};
		var label = labels[status] || labels.none;
		var text = status === 'full_audio' ? 'RU+' : 'RU';
		return (
			'<span class="nooksc-badge nooksc-badge--ru-' + escapeHtml(status || 'none') + '" title="' + escapeHtml(label) + '" aria-label="' + escapeHtml(label) + '">' +
			text +
			'</span>'
		);
	}

	function SteamCalendarWidget(root) {
		this.root = root;
		this.year = parseInt(root.getAttribute('data-year'), 10) || new Date().getFullYear();
		this.month = parseInt(root.getAttribute('data-month'), 10) || (new Date().getMonth() + 1);
		this.maxPerDay = parseInt(root.getAttribute('data-max-per-day'), 10) || 4;
		this.source = root.getAttribute('data-source') || 'popular';
		this.filter = 'all';
		this.data = null;
		this.loading = false;
		this.error = null;
		this.cache = {};
		this.requestId = 0;

		this.bindEvents();
		this.loadMonth(this.year, this.month);
	}

	SteamCalendarWidget.prototype.bindEvents = function () {
		var self = this;
		this.root.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-action]');
			if (!btn) {
				return;
			}
			var action = btn.getAttribute('data-action');
			if (action === 'prev') {
				self.shiftMonth(-1);
			} else if (action === 'next') {
				self.shiftMonth(1);
			} else if (action === 'today') {
				self.goToday();
			} else if (action === 'retry') {
				delete self.cache[self.year + '-' + self.month];
				self.loadMonth(self.year, self.month);
			} else if (action === 'filter') {
				self.filter = btn.getAttribute('data-filter') || 'all';
				self.render();
			} else if (action === 'more') {
				var dateKey = btn.getAttribute('data-date');
				self.openDayModal(dateKey);
			}
		});
	};

	SteamCalendarWidget.prototype.shiftMonth = function (delta) {
		var m = this.month + delta;
		var y = this.year;
		if (m < 1) {
			m = 12;
			y -= 1;
		} else if (m > 12) {
			m = 1;
			y += 1;
		}
		this.loadMonth(y, m);
	};

	SteamCalendarWidget.prototype.goToday = function () {
		var today = cfg.today || '';
		var parts = today.split('-');
		if (parts.length === 3) {
			this.loadMonth(parseInt(parts[0], 10), parseInt(parts[1], 10));
		} else {
			var d = new Date();
			this.loadMonth(d.getFullYear(), d.getMonth() + 1);
		}
	};

	SteamCalendarWidget.prototype.loadMonth = function (year, month) {
		var self = this;
		this.year = year;
		this.month = month;
		this.error = null;

		var cacheKey = year + '-' + month;
		if (this.cache[cacheKey]) {
			this.data = this.cache[cacheKey];
			this.loading = false;
			this.render();
			return;
		}

		this.loading = true;
		this.render();

		var reqId = ++this.requestId;
		var url = cfg.restUrl + (cfg.restUrl.indexOf('?') === -1 ? '?' : '&') +
			'year=' + encodeURIComponent(year) +
			'&month=' + encodeURIComponent(month) +
			'&source=' + encodeURIComponent(this.source);

		fetch(url, { credentials: 'same-origin' })
			.then(function (resp) {
				if (!resp.ok) {
					throw new Error('HTTP ' + resp.status);
				}
				return resp.json();
			})
			.then(function (json) {
				if (reqId !== self.requestId) {
					return;
				}
				self.cache[cacheKey] = json;
				self.data = json;
				self.loading = false;
				self.render();
			})
			.catch(function (err) {
				if (reqId !== self.requestId) {
					return;
				}
				self.loading = false;
				self.error = err && err.message ? err.message : 'Request failed';
				self.render();
			});
	};

	SteamCalendarWidget.prototype.matchesFilter = function (game) {
		if (this.filter === 'deck') {
			return game.steam_deck === 'verified' || game.steam_deck === 'playable';
		}
		if (this.filter === 'gamepad') {
			return game.gamepad === 'full' || game.gamepad === 'partial';
		}
		if (this.filter === 'russian') {
			return game.russian === 'full_audio' || game.russian === 'interface';
		}
		return true;
	};

	SteamCalendarWidget.prototype.getFilteredDays = function () {
		var days = (this.data && this.data.days) || {};
		var filtered = {};
		var total = 0;

		Object.keys(days).forEach(function (dateKey) {
			var list = days[dateKey].filter(this.matchesFilter, this);
			if (list.length > 0) {
				filtered[dateKey] = list;
				total += list.length;
			}
		}, this);

		return { days: filtered, total: total };
	};

	SteamCalendarWidget.prototype.renderGameCard = function (game) {
		var thumb = game.image
			? '<img class="nooksc-game-thumb" src="' + escapeHtml(game.image) + '" alt="' + escapeHtml(game.name) + '" loading="lazy" />'
			: '';
		return (
			'<a class="nooksc-game-card" href="' + escapeHtml(game.url) + '" target="_blank" rel="noopener noreferrer" title="' + escapeHtml(game.name + ' — ' + t('openOnSteam', 'Open on Steam')) + '">' +
				thumb +
				'<span class="nooksc-game-title">' + escapeHtml(game.name) + '</span>' +
				'<span class="nooksc-badges">' +
					getDeckBadge(game.steam_deck) +
					getGamepadBadge(game.gamepad) +
					getRussianBadge(game.russian) +
				'</span>' +
			'</a>'
		);
	};

	SteamCalendarWidget.prototype.render = function () {
		var months = i18n.months || ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
		var weekdays = i18n.weekdays || ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
		var monthLabel = (months[this.month - 1] || this.month) + ' ' + this.year;
		var summary = (this.data && this.data.summary) || {
			total_games: 0,
			deck_verified: 0,
			deck_playable: 0,
			gamepad_supported: 0,
			russian_supported: 0
		};
		var deckCount = (summary.deck_verified || 0) + (summary.deck_playable || 0);

		var html = '';

		// Header
		html += '<div class="nooksc-header">';
		html += '  <div class="nooksc-nav">';
		html += '    <button type="button" class="nooksc-nav-btn nooksc-nav-btn--icon" data-action="prev" aria-label="' + escapeHtml(t('prevMonth', 'Previous month')) + '">&#8249;</button>';
		html += '    <h3 class="nooksc-month-title">' + escapeHtml(monthLabel) + '</h3>';
		html += '    <button type="button" class="nooksc-nav-btn nooksc-nav-btn--icon" data-action="next" aria-label="' + escapeHtml(t('nextMonth', 'Next month')) + '">&#8250;</button>';
		html += '    <button type="button" class="nooksc-nav-btn" data-action="today">' + escapeHtml(t('today', 'Today')) + '</button>';
		html += '  </div>';
		if (!this.loading && !this.error && this.data) {
			html += '  <div class="nooksc-meta">' + escapeHtml(t('gamesCount', 'Releases: %d').replace('%d', String(summary.total_games || 0))) + '</div>';
		}
		html += '</div>';

		// Filters
		var filterDefs = [
			{ id: 'all', label: t('filterAll', 'All'), count: summary.total_games || 0 },
			{ id: 'deck', label: t('filterDeck', 'Steam Deck'), count: deckCount },
			{ id: 'gamepad', label: t('filterGamepad', 'Gamepad'), count: summary.gamepad_supported || 0 },
			{ id: 'russian', label: t('filterRussian', 'Russian'), count: summary.russian_supported || 0 }
		];

		html += '<div class="nooksc-filters" role="group">';
		filterDefs.forEach(function (f) {
			var active = this.filter === f.id ? ' is-active' : '';
			html += '<button type="button" class="nooksc-filter-btn' + active + '" data-action="filter" data-filter="' + f.id + '">' +
				escapeHtml(f.label) +
				'<span class="nooksc-filter-count">' + f.count + '</span>' +
				'</button>';
		}, this);
		html += '</div>';

		// Body
		if (this.loading) {
			html += '<div class="nooksc-status"><div class="nooksc-spinner"></div><div>' + escapeHtml(t('loading', 'Loading Steam releases...')) + '</div></div>';
		} else if (this.error) {
			html += '<div class="nooksc-status"><p>' + escapeHtml(t('errorTitle', 'Could not load Steam data.')) + ' (' + escapeHtml(this.error) + ')</p>' +
				'<button type="button" class="nooksc-nav-btn" data-action="retry">' + escapeHtml(t('retry', 'Retry')) + '</button></div>';
		} else {
			var filtered = this.getFilteredDays();

			// Weekdays header
			html += '<div class="nooksc-weekdays">';
			weekdays.forEach(function (wd) {
				html += '<div class="nooksc-weekday">' + escapeHtml(wd) + '</div>';
			});
			html += '</div>';

			// Calendar cells (Monday-first)
			var firstDate = new Date(Date.UTC(this.year, this.month - 1, 1));
			var startOffset = (firstDate.getUTCDay() + 6) % 7; // 0=Mon .. 6=Sun
			var daysInMonth = new Date(Date.UTC(this.year, this.month, 0)).getUTCDate();
			var prevMonthDays = new Date(Date.UTC(this.year, this.month - 1, 0)).getUTCDate();
			var totalCells = Math.ceil((startOffset + daysInMonth) / 7) * 7;
			var todayStr = cfg.today || '';

			html += '<div class="nooksc-grid">';
			for (var i = 0; i < totalCells; i++) {
				var dayNum = i - startOffset + 1;
				if (dayNum < 1) {
					html += '<div class="nooksc-day nooksc-day--outside"><div class="nooksc-day-head"><span class="nooksc-day-num">' + (prevMonthDays + dayNum) + '</span></div></div>';
					continue;
				}
				if (dayNum > daysInMonth) {
					html += '<div class="nooksc-day nooksc-day--outside"><div class="nooksc-day-head"><span class="nooksc-day-num">' + (dayNum - daysInMonth) + '</span></div></div>';
					continue;
				}

				var dateKey = this.year + '-' + pad2(this.month) + '-' + pad2(dayNum);
				var games = filtered.days[dateKey] || [];
				var cls = 'nooksc-day';
				if (dateKey === todayStr) {
					cls += ' nooksc-day--today';
				}
				if (games.length === 0) {
					cls += ' nooksc-day--empty';
				}

				html += '<div class="' + cls + '" data-date="' + dateKey + '">';
				html += '  <div class="nooksc-day-head">';
				html += '    <span class="nooksc-day-num">' + dayNum + '</span>';
				if (games.length > 0) {
					html += '    <span class="nooksc-day-count">' + games.length + '</span>';
				}
				html += '  </div>';

				if (games.length > 0) {
					html += '  <div class="nooksc-day-games">';
					var visible = games.slice(0, this.maxPerDay);
					for (var g = 0; g < visible.length; g++) {
						html += this.renderGameCard(visible[g]);
					}
					html += '  </div>';

					if (games.length > this.maxPerDay) {
						var extra = games.length - this.maxPerDay;
						html += '  <button type="button" class="nooksc-more-btn" data-action="more" data-date="' + dateKey + '">' +
							escapeHtml(t('moreGames', '+%d more').replace('%d', String(extra))) +
							'</button>';
					}
				}
				html += '</div>';
			}
			html += '</div>';

			if (filtered.total === 0) {
				html += '<div class="nooksc-status" style="margin-top:10px">' + escapeHtml(t('noGamesMonth', 'No releases found for this month with the selected filters.')) + '</div>';
			}
		}

		// Legend
		html += '<div class="nooksc-legend">';
		html += '  <span><strong>' + escapeHtml(t('legendTitle', 'Legend:')) + '</strong></span>';
		html += '  <span class="nooksc-legend-item">' + getDeckBadge('verified') + ' ' + escapeHtml(t('deckVerified', 'Steam Deck: Verified')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getDeckBadge('playable') + ' ' + escapeHtml(t('deckPlayable', 'Steam Deck: Playable')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getDeckBadge('unsupported') + ' ' + escapeHtml(t('deckUnsupported', 'Steam Deck: Unsupported')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getDeckBadge('unknown') + ' ' + escapeHtml(t('deckUnknown', 'Steam Deck: Unknown')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getGamepadBadge('full') + ' ' + escapeHtml(t('gamepadFull', 'Full controller support')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getGamepadBadge('partial') + ' ' + escapeHtml(t('gamepadPartial', 'Partial controller support')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getRussianBadge('interface') + ' ' + escapeHtml(t('ruInterface', 'Russian: interface / subtitles')) + '</span>';
		html += '  <span class="nooksc-legend-item">' + getRussianBadge('full_audio') + ' ' + escapeHtml(t('ruAudio', 'Russian: full audio')) + '</span>';
		html += '</div>';

		this.root.innerHTML = html;
	};

	SteamCalendarWidget.prototype.openDayModal = function (dateKey) {
		var filtered = this.getFilteredDays();
		var games = filtered.days[dateKey] || [];
		if (!games.length) {
			return;
		}

		var backdrop = document.createElement('div');
		backdrop.className = 'nooksc-modal-backdrop';
		backdrop.setAttribute('role', 'dialog');
		backdrop.setAttribute('aria-modal', 'true');

		var cardsHtml = '';
		games.forEach(function (game) {
			var imgSrc = game.header_image || game.image || '';
			var thumb = imgSrc
				? '<img class="nooksc-modal-thumb" src="' + escapeHtml(imgSrc) + '" alt="' + escapeHtml(game.name) + '" loading="lazy" />'
				: '';
			var desc = game.short_description
				? '<div class="nooksc-modal-desc">' + escapeHtml(game.short_description) + '</div>'
				: '';

			cardsHtml +=
				'<a class="nooksc-modal-card" href="' + escapeHtml(game.url) + '" target="_blank" rel="noopener noreferrer">' +
					thumb +
					'<div class="nooksc-modal-info">' +
						'<div class="nooksc-modal-game-title">' + escapeHtml(game.name) + '</div>' +
						desc +
						'<div class="nooksc-badges">' +
							getDeckBadge(game.steam_deck) +
							getGamepadBadge(game.gamepad) +
							getRussianBadge(game.russian) +
						'</div>' +
					'</div>' +
				'</a>';
		});

		backdrop.innerHTML =
			'<div class="nooksc-modal">' +
				'<div class="nooksc-modal-header">' +
					'<h4 class="nooksc-modal-title">' + escapeHtml(dateKey) + ' (' + games.length + ')</h4>' +
					'<button type="button" class="nooksc-modal-close" aria-label="' + escapeHtml(t('close', 'Close')) + '">&times;</button>' +
				'</div>' +
				'<div class="nooksc-modal-body">' + cardsHtml + '</div>' +
			'</div>';

		function closeModal() {
			if (backdrop.parentNode) {
				backdrop.parentNode.removeChild(backdrop);
			}
			document.removeEventListener('keydown', onKeyDown);
		}

		function onKeyDown(e) {
			if (e.key === 'Escape') {
				closeModal();
			}
		}

		backdrop.addEventListener('click', function (e) {
			if (e.target === backdrop || e.target.closest('.nooksc-modal-close')) {
				closeModal();
			}
		});
		document.addEventListener('keydown', onKeyDown);
		document.body.appendChild(backdrop);
	};

	function initAll() {
		var nodes = document.querySelectorAll('.nooksc-calendar');
		for (var i = 0; i < nodes.length; i++) {
			if (!nodes[i].__nookscInit) {
				nodes[i].__nookscInit = true;
				new SteamCalendarWidget(nodes[i]);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAll);
	} else {
		initAll();
	}
})();
