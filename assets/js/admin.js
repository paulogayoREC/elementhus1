(() => {
  const adminScript = document.currentScript;
  const apiBase = adminScript?.src
    ? new URL("../../api/", adminScript.src).toString()
    : new URL("/api/", window.location.origin).toString();

  const state = {
    csrfToken: "",
    user: null,
    activeTab: "analytics",
    periodDays: 30,
    analytics: null,
    usersData: null,
    settings: null,
    usersQuery: {
      q: "",
      role: "all",
      status: "all",
      page: 1,
      perPage: 12
    }
  };

  const els = {
    gate: document.querySelector("[data-admin-gate]"),
    gateTitle: document.querySelector("[data-admin-gate-title]"),
    gateMessage: document.querySelector("[data-admin-gate-message]"),
    gateActions: document.querySelector("[data-admin-gate-actions]"),
    app: document.querySelector("[data-admin-app]"),
    welcome: document.querySelector("[data-admin-welcome]"),
    refreshBtn: document.querySelector("[data-admin-refresh]"),
    periodButtons: Array.from(document.querySelectorAll("[data-period]")),
    tabs: Array.from(document.querySelectorAll("[data-admin-tab]")),
    panels: Array.from(document.querySelectorAll("[data-admin-panel]")),
    usersBadge: document.querySelector("[data-admin-users-badge]"),
    topPages: document.querySelector("[data-top-pages]"),
    trafficSources: document.querySelector("[data-traffic-sources]"),
    ratingDistribution: document.querySelector("[data-rating-distribution]"),
    lofiSummary: document.querySelector("[data-lofi-summary]"),
    devicesLegend: document.querySelector("[data-devices-legend]"),
    donutCenter: document.querySelector("[data-donut-center]"),
    usersSearch: document.querySelector("[data-users-search]"),
    usersRoleFilter: document.querySelector("[data-users-role-filter]"),
    usersStatusFilter: document.querySelector("[data-users-status-filter]"),
    usersExportBtn: document.querySelector("[data-users-export]"),
    usersTbody: document.querySelector("[data-users-tbody]"),
    usersPageInfo: document.querySelector("[data-users-page-info]"),
    usersPrevBtn: document.querySelector("[data-users-prev]"),
    usersNextBtn: document.querySelector("[data-users-next]"),
    maintenanceBadge: document.querySelector("[data-maintenance-badge]"),
    maintenanceToggleBtn: document.querySelector("[data-maintenance-toggle]"),
    settingsPhp: document.querySelector("[data-settings-php]"),
    settingsTables: document.querySelector("[data-settings-tables]"),
    settingsMeta: document.querySelector("[data-settings-meta]"),
    confirmShell: document.querySelector("[data-admin-confirm]"),
    confirmTitle: document.querySelector("[data-confirm-title]"),
    confirmBody: document.querySelector("[data-confirm-body]"),
    confirmOk: document.querySelector("[data-confirm-ok]"),
    confirmCancels: Array.from(document.querySelectorAll("[data-confirm-cancel]")),
    toast: document.querySelector("[data-admin-toast]")
  };

  let toastTimer = null;
  const showToast = (message, isError = false) => {
    if (!els.toast) return;
    els.toast.textContent = message;
    els.toast.classList.toggle("is-error", isError);
    els.toast.hidden = false;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      els.toast.hidden = true;
    }, 4200);
  };

  let pendingConfirmResolve = null;
  const askConfirm = (title, body, confirmLabel = "Confirmar") => new Promise((resolve) => {
    if (!els.confirmShell) {
      resolve(false);
      return;
    }
    pendingConfirmResolve = resolve;
    els.confirmTitle.textContent = title;
    els.confirmBody.textContent = body;
    els.confirmOk.textContent = confirmLabel;
    els.confirmShell.hidden = false;
    els.confirmOk.focus();
  });

  const closeConfirm = (result) => {
    if (!els.confirmShell) return;
    els.confirmShell.hidden = true;
    if (pendingConfirmResolve) {
      const resolver = pendingConfirmResolve;
      pendingConfirmResolve = null;
      resolver(result);
    }
  };

  els.confirmOk?.addEventListener("click", () => closeConfirm(true));
  els.confirmCancels.forEach((btn) => btn.addEventListener("click", () => closeConfirm(false)));
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && els.confirmShell && !els.confirmShell.hidden) {
      closeConfirm(false);
    }
  });

  const apiRequest = async (endpointWithQuery, options = {}) => {
    const [path, query = ""] = endpointWithQuery.split("?");
    const headers = {
      Accept: "application/json",
      ...(options.headers || {})
    };

    if (options.body) {
      headers["Content-Type"] = "application/json";
      headers["X-CSRF-Token"] = state.csrfToken;
    }

    const response = await fetch(`${apiBase}${path}.php${query ? `?${query}` : ""}`, {
      credentials: "same-origin",
      ...options,
      headers
    });

    let data = {};
    try {
      data = await response.json();
    } catch {
      data = {};
    }

    if (!response.ok || data.ok === false) {
      const error = new Error(data.message || "Falha ao comunicar com a API administrativa.");
      error.status = response.status;
      throw error;
    }

    return data;
  };

  const formatNumber = (value) => new Intl.NumberFormat("pt-BR").format(Number(value || 0));

  const formatShortDate = (isoDate) => {
    if (!isoDate) return "-";
    const parts = String(isoDate).slice(0, 10).split("-");
    if (parts.length !== 3) return isoDate;
    return `${parts[2]}/${parts[1]}`;
  };

  const formatDateTime = (raw) => {
    if (!raw) return "Nunca";
    const normalized = String(raw).replace(" ", "T");
    const parsed = new Date(normalized.endsWith("Z") ? normalized : `${normalized}Z`);
    if (Number.isNaN(parsed.getTime())) return String(raw);
    return new Intl.DateTimeFormat("pt-BR", {
      day: "2-digit",
      month: "2-digit",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit"
    }).format(parsed);
  };

  const getInitials = (name) => {
    const parts = String(name || "U").trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return "U";
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
  };

  const setGateState = (title, message, showActions = true) => {
    if (els.app) els.app.hidden = true;
    if (els.gate) els.gate.hidden = false;
    if (els.gateTitle) els.gateTitle.textContent = title;
    if (els.gateMessage) els.gateMessage.textContent = message;
    if (els.gateActions) els.gateActions.hidden = !showActions;
  };

  const showAdminApp = () => {
    if (els.gate) els.gate.hidden = true;
    if (els.app) els.app.hidden = false;
    if (els.welcome && state.user) {
      const roleTag = state.user.isPrimaryAdmin ? "Administrador Principal" : "Administrador";
      els.welcome.textContent = `${state.user.name} (${state.user.email}) · ${roleTag}`;
    }
  };

  /* ========================================================================
     Engine de Gráficos Profissionais HiDPI (Canvas 2D — 100% Paleta Original)
     ======================================================================== */

  const setupHiDpiCanvas = (canvas) => {
    const rect = canvas.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const width = Math.max(240, Math.round(rect.width));
    const height = Math.max(160, Math.round(rect.height));
    canvas.width = Math.round(width * dpr);
    canvas.height = Math.round(height * dpr);
    const ctx = canvas.getContext("2d");
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    return { ctx, width, height };
  };

  const drawSmoothLine = (ctx, points) => {
    if (points.length === 0) return;
    ctx.beginPath();
    ctx.moveTo(points[0].x, points[0].y);
    for (let i = 0; i < points.length - 1; i++) {
      const curr = points[i];
      const next = points[i + 1];
      const midX = (curr.x + next.x) / 2;
      ctx.bezierCurveTo(midX, curr.y, midX, next.y, next.x, next.y);
    }
  };

  const chartCleanupFns = [];
  const registerChartListener = (el, type, fn) => {
    el.addEventListener(type, fn);
    chartCleanupFns.push(() => el.removeEventListener(type, fn));
  };

  const clearChartListeners = () => {
    while (chartCleanupFns.length) {
      const fn = chartCleanupFns.pop();
      fn();
    }
  };

  const renderTrafficChart = (series) => {
    const canvas = document.getElementById("chart-traffic");
    const tooltip = document.querySelector('[data-chart-tooltip="traffic"]');
    if (!canvas || !series?.dates?.length) return;

    const { ctx, width, height } = setupHiDpiCanvas(canvas);
    const pad = { top: 18, right: 16, bottom: 28, left: 42 };
    const plotW = width - pad.left - pad.right;
    const plotH = height - pad.top - pad.bottom;

    const dates = series.dates;
    const views = series.pageviews || [];
    const visitors = series.uniqueVisitors || [];
    const maxVal = Math.max(4, ...views, ...visitors);
    const niceMax = Math.ceil(maxVal * 1.15);

    const stepX = dates.length > 1 ? plotW / (dates.length - 1) : plotW;
    const toPoint = (val, index) => ({
      x: pad.left + index * stepX,
      y: pad.top + plotH - (val / niceMax) * plotH
    });

    const viewPts = views.map(toPoint);
    const visitorPts = visitors.map(toPoint);

    const draw = (hoverIndex = -1) => {
      ctx.clearRect(0, 0, width, height);

      // Grid horizontal
      const gridLines = 4;
      ctx.font = '600 10px "JetBrains Mono", monospace';
      ctx.textAlign = "right";
      ctx.textBaseline = "middle";
      for (let i = 0; i <= gridLines; i++) {
        const y = pad.top + (plotH / gridLines) * i;
        const val = Math.round(niceMax - (niceMax / gridLines) * i);
        ctx.strokeStyle = "rgba(250, 235, 209, 0.08)";
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, y);
        ctx.lineTo(width - pad.right, y);
        ctx.stroke();

        ctx.fillStyle = "rgba(250, 235, 209, 0.5)";
        ctx.fillText(formatNumber(val), pad.left - 8, y);
      }

      // Rótulos X espaçados
      const labelStep = Math.max(1, Math.ceil(dates.length / 7));
      ctx.textAlign = "center";
      ctx.textBaseline = "top";
      dates.forEach((d, idx) => {
        if (idx % labelStep === 0 || idx === dates.length - 1) {
          ctx.fillStyle = "rgba(250, 235, 209, 0.5)";
          ctx.fillText(formatShortDate(d), pad.left + idx * stepX, height - 18);
        }
      });

      // Área azul (Visualizações)
      drawSmoothLine(ctx, viewPts);
      ctx.lineTo(viewPts[viewPts.length - 1].x, pad.top + plotH);
      ctx.lineTo(viewPts[0].x, pad.top + plotH);
      ctx.closePath();
      const blueGrad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
      blueGrad.addColorStop(0, "rgba(37, 125, 167, 0.38)");
      blueGrad.addColorStop(1, "rgba(37, 125, 167, 0.01)");
      ctx.fillStyle = blueGrad;
      ctx.fill();

      drawSmoothLine(ctx, viewPts);
      ctx.strokeStyle = "#257da7";
      ctx.lineWidth = 2.2;
      ctx.stroke();

      // Área bronze (Visitantes únicos)
      drawSmoothLine(ctx, visitorPts);
      ctx.lineTo(visitorPts[visitorPts.length - 1].x, pad.top + plotH);
      ctx.lineTo(visitorPts[0].x, pad.top + plotH);
      ctx.closePath();
      const bronzeGrad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
      bronzeGrad.addColorStop(0, "rgba(194, 159, 115, 0.28)");
      bronzeGrad.addColorStop(1, "rgba(194, 159, 115, 0.01)");
      ctx.fillStyle = bronzeGrad;
      ctx.fill();

      drawSmoothLine(ctx, visitorPts);
      ctx.strokeStyle = "#c29f73";
      ctx.lineWidth = 2;
      ctx.stroke();

      // Crosshair interativo
      if (hoverIndex >= 0 && hoverIndex < dates.length) {
        const vp = viewPts[hoverIndex];
        const up = visitorPts[hoverIndex];

        ctx.strokeStyle = "rgba(250, 235, 209, 0.28)";
        ctx.setLineDash([4, 4]);
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(vp.x, pad.top);
        ctx.lineTo(vp.x, pad.top + plotH);
        ctx.stroke();
        ctx.setLineDash([]);

        [
          { pt: vp, color: "#257da7" },
          { pt: up, color: "#c29f73" }
        ].forEach(({ pt, color }) => {
          ctx.beginPath();
          ctx.arc(pt.x, pt.y, 4.5, 0, Math.PI * 2);
          ctx.fillStyle = color;
          ctx.fill();
          ctx.lineWidth = 2;
          ctx.strokeStyle = "#faebd1";
          ctx.stroke();
        });
      }
    };

    draw();

    const onMove = (event) => {
      const rect = canvas.getBoundingClientRect();
      const relX = event.clientX - rect.left - pad.left;
      const idx = Math.max(0, Math.min(dates.length - 1, Math.round(relX / stepX)));
      draw(idx);
      if (tooltip) {
        tooltip.textContent = "";
        const heading = document.createElement("strong");
        heading.textContent = formatShortDate(dates[idx]);
        const row1 = document.createElement("div");
        row1.innerHTML = `<span>Visualizações</span><span>${formatNumber(views[idx])}</span>`;
        const row2 = document.createElement("div");
        row2.innerHTML = `<span>Visitantes</span><span>${formatNumber(visitors[idx])}</span>`;
        tooltip.append(heading, row1, row2);
        tooltip.hidden = false;
        const left = Math.min(width - 170, Math.max(8, viewPts[idx].x + 12));
        tooltip.style.left = `${left}px`;
        tooltip.style.top = "10px";
      }
    };

    const onLeave = () => {
      draw(-1);
      if (tooltip) tooltip.hidden = true;
    };

    registerChartListener(canvas, "mousemove", onMove);
    registerChartListener(canvas, "mouseleave", onLeave);
  };

  const renderUsersChart = (series) => {
    const canvas = document.getElementById("chart-users");
    const tooltip = document.querySelector('[data-chart-tooltip="users"]');
    if (!canvas || !series?.dates?.length) return;

    const { ctx, width, height } = setupHiDpiCanvas(canvas);
    const pad = { top: 18, right: 14, bottom: 28, left: 38 };
    const plotW = width - pad.left - pad.right;
    const plotH = height - pad.top - pad.bottom;

    const dates = series.dates;
    const cumulative = series.cumulativeUsers || [];
    const dailyNew = series.newUsers || [];
    const maxCum = Math.max(4, ...cumulative);
    const niceCum = Math.ceil(maxCum * 1.15);
    const maxDaily = Math.max(2, ...dailyNew);

    const stepX = dates.length > 1 ? plotW / (dates.length - 1) : plotW;
    const barW = Math.max(3, Math.min(12, plotW / Math.max(dates.length, 1) * 0.55));
    const cumPts = cumulative.map((val, i) => ({
      x: pad.left + i * stepX,
      y: pad.top + plotH - (val / niceCum) * plotH
    }));

    const draw = (hoverIndex = -1) => {
      ctx.clearRect(0, 0, width, height);

      const gridLines = 4;
      ctx.font = '600 10px "JetBrains Mono", monospace';
      ctx.textAlign = "right";
      ctx.textBaseline = "middle";
      for (let i = 0; i <= gridLines; i++) {
        const y = pad.top + (plotH / gridLines) * i;
        const val = Math.round(niceCum - (niceCum / gridLines) * i);
        ctx.strokeStyle = "rgba(250, 235, 209, 0.08)";
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, y);
        ctx.lineTo(width - pad.right, y);
        ctx.stroke();

        ctx.fillStyle = "rgba(250, 235, 209, 0.5)";
        ctx.fillText(formatNumber(val), pad.left - 7, y);
      }

      const labelStep = Math.max(1, Math.ceil(dates.length / 5));
      ctx.textAlign = "center";
      ctx.textBaseline = "top";
      dates.forEach((d, idx) => {
        if (idx % labelStep === 0 || idx === dates.length - 1) {
          ctx.fillStyle = "rgba(250, 235, 209, 0.5)";
          ctx.fillText(formatShortDate(d), pad.left + idx * stepX, height - 18);
        }
      });

      // Barras de novos cadastros
      dailyNew.forEach((val, idx) => {
        if (val <= 0) return;
        const barH = (val / maxDaily) * (plotH * 0.45);
        const x = pad.left + idx * stepX - barW / 2;
        const y = pad.top + plotH - barH;
        ctx.fillStyle = idx === hoverIndex ? "rgba(194, 159, 115, 0.85)" : "rgba(194, 159, 115, 0.45)";
        ctx.fillRect(x, y, barW, barH);
      });

      // Curva acumulada
      drawSmoothLine(ctx, cumPts);
      ctx.lineTo(cumPts[cumPts.length - 1].x, pad.top + plotH);
      ctx.lineTo(cumPts[0].x, pad.top + plotH);
      ctx.closePath();
      const grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
      grad.addColorStop(0, "rgba(250, 235, 209, 0.2)");
      grad.addColorStop(1, "rgba(250, 235, 209, 0.01)");
      ctx.fillStyle = grad;
      ctx.fill();

      drawSmoothLine(ctx, cumPts);
      ctx.strokeStyle = "#faebd1";
      ctx.lineWidth = 2;
      ctx.stroke();

      if (hoverIndex >= 0 && hoverIndex < dates.length) {
        const pt = cumPts[hoverIndex];
        ctx.beginPath();
        ctx.arc(pt.x, pt.y, 4.5, 0, Math.PI * 2);
        ctx.fillStyle = "#257da7";
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = "#faebd1";
        ctx.stroke();
      }
    };

    draw();

    const onMove = (event) => {
      const rect = canvas.getBoundingClientRect();
      const relX = event.clientX - rect.left - pad.left;
      const idx = Math.max(0, Math.min(dates.length - 1, Math.round(relX / stepX)));
      draw(idx);
      if (tooltip) {
        tooltip.textContent = "";
        const heading = document.createElement("strong");
        heading.textContent = formatShortDate(dates[idx]);
        const row1 = document.createElement("div");
        row1.innerHTML = `<span>Total contas</span><span>${formatNumber(cumulative[idx])}</span>`;
        const row2 = document.createElement("div");
        row2.innerHTML = `<span>Novos no dia</span><span>+${formatNumber(dailyNew[idx])}</span>`;
        tooltip.append(heading, row1, row2);
        tooltip.hidden = false;
        const left = Math.min(width - 170, Math.max(8, cumPts[idx].x + 10));
        tooltip.style.left = `${left}px`;
        tooltip.style.top = "10px";
      }
    };

    const onLeave = () => {
      draw(-1);
      if (tooltip) tooltip.hidden = true;
    };

    registerChartListener(canvas, "mousemove", onMove);
    registerChartListener(canvas, "mouseleave", onLeave);
  };

  const renderDevicesDonut = (devices = []) => {
    const canvas = document.getElementById("chart-devices");
    if (!canvas) return;

    const colors = {
      desktop: "#257da7",
      mobile: "#c29f73",
      tablet: "#faebd1"
    };

    const total = devices.reduce((sum, item) => sum + Number(item.views || 0), 0);
    const rect = canvas.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const size = Math.max(140, Math.round(rect.width || 180));
    canvas.width = Math.round(size * dpr);
    canvas.height = Math.round(size * dpr);
    const ctx = canvas.getContext("2d");
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const cx = size / 2;
    const cy = size / 2;
    const radius = size * 0.4;
    const lineWidth = size * 0.13;

    ctx.clearRect(0, 0, size, size);

    if (total <= 0) {
      ctx.beginPath();
      ctx.arc(cx, cy, radius, 0, Math.PI * 2);
      ctx.strokeStyle = "rgba(250, 235, 209, 0.14)";
      ctx.lineWidth = lineWidth;
      ctx.stroke();
    } else {
      let startAngle = -Math.PI / 2;
      devices.forEach((item) => {
        const val = Number(item.views || 0);
        if (val <= 0) return;
        const sweep = (val / total) * Math.PI * 2;
        ctx.beginPath();
        ctx.arc(cx, cy, radius, startAngle, startAngle + sweep);
        ctx.strokeStyle = colors[item.key] || "#257da7";
        ctx.lineWidth = lineWidth;
        ctx.lineCap = "butt";
        ctx.stroke();
        startAngle += sweep;
      });
    }

    if (els.donutCenter) {
      els.donutCenter.textContent = "";
      const strong = document.createElement("strong");
      strong.textContent = formatNumber(total);
      const span = document.createElement("span");
      span.textContent = total === 1 ? "acesso" : "acessos";
      els.donutCenter.append(strong, span);
    }

    if (els.devicesLegend) {
      els.devicesLegend.textContent = "";
      devices.forEach((item) => {
        const val = Number(item.views || 0);
        const pct = total > 0 ? Math.round((val / total) * 100) : 0;
        const li = document.createElement("li");

        const label = document.createElement("span");
        label.className = "admin-donut-legend-label";
        const dot = document.createElement("i");
        dot.className = "legend-dot";
        dot.style.background = colors[item.key] || "#257da7";
        label.append(dot, document.createTextNode(item.label));

        const metric = document.createElement("span");
        metric.className = "admin-donut-legend-val";
        metric.textContent = `${formatNumber(val)} (${pct}%)`;

        li.append(label, metric);
        els.devicesLegend.appendChild(li);
      });
    }
  };

  const renderBarList = (container, rows, emptyMessage) => {
    if (!container) return;
    container.textContent = "";

    if (!rows.length) {
      const p = document.createElement("p");
      p.className = "admin-empty-hint";
      p.textContent = emptyMessage;
      container.appendChild(p);
      return;
    }

    const maxVal = Math.max(1, ...rows.map((r) => Number(r.value || 0)));

    rows.forEach((row) => {
      const wrapper = document.createElement("div");
      wrapper.className = "admin-bar-row";

      const meta = document.createElement("div");
      meta.className = "admin-bar-meta";
      const label = document.createElement("span");
      label.textContent = row.label;
      label.title = row.label;
      const val = document.createElement("strong");
      val.textContent = row.display;
      meta.append(label, val);

      const track = document.createElement("div");
      track.className = "admin-bar-track";
      const fill = document.createElement("div");
      fill.className = "admin-bar-fill";
      fill.style.width = `${Math.max(4, Math.round((Number(row.value || 0) / maxVal) * 100))}%`;
      track.appendChild(fill);

      wrapper.append(meta, track);
      container.appendChild(wrapper);
    });
  };

  const setKpi = (key, valueText, delta, subText) => {
    const valEl = document.querySelector(`[data-kpi-value="${key}"]`);
    const deltaEl = document.querySelector(`[data-kpi-delta="${key}"]`);
    const subEl = document.querySelector(`[data-kpi-sub="${key}"]`);

    if (valEl) valEl.textContent = valueText;
    if (subEl) subEl.textContent = subText;
    if (deltaEl) {
      const numeric = Number(delta || 0);
      deltaEl.textContent = `${numeric > 0 ? "+" : ""}${numeric}%`;
      deltaEl.classList.toggle("is-positive", numeric > 0);
      deltaEl.classList.toggle("is-negative", numeric < 0);
    }
  };

  const renderAnalytics = (analytics) => {
    if (!analytics) return;
    const { kpis, series, topPages, trafficSources, devices, ratingDistribution } = analytics;

    setKpi(
      "pageviews",
      formatNumber(kpis.pageviews.value),
      kpis.pageviews.deltaPercent,
      `Período anterior: ${formatNumber(kpis.pageviews.previous)}`
    );

    setKpi(
      "visitors",
      formatNumber(kpis.uniqueVisitors.value),
      kpis.uniqueVisitors.deltaPercent,
      `Período anterior: ${formatNumber(kpis.uniqueVisitors.previous)}`
    );

    setKpi(
      "users",
      formatNumber(kpis.users.total),
      kpis.users.deltaPercent,
      `+${formatNumber(kpis.users.newInPeriod)} novos nos últimos ${analytics.periodDays}d`
    );

    setKpi(
      "engagement",
      formatNumber(kpis.engagement.totalComments),
      kpis.engagement.deltaPercent,
      `Nota média: ${Number(kpis.engagement.avgCommunityRating || 0).toFixed(1)} ★ · +${formatNumber(kpis.engagement.newCommentsInPeriod)} no período`
    );

    if (els.usersBadge) {
      els.usersBadge.textContent = formatNumber(kpis.users.total);
    }

    if (els.lofiSummary) {
      els.lofiSummary.textContent = `Lo-Fi: ${formatNumber(kpis.engagement.lofiRatingsCount)} votos (${Number(kpis.engagement.lofiAvgRating || 0).toFixed(1)} ★)`;
    }

    clearChartListeners();
    renderTrafficChart(series);
    renderUsersChart(series);
    renderDevicesDonut(devices);

    renderBarList(
      els.topPages,
      (topPages || []).map((p) => ({
        label: p.path,
        value: p.views,
        display: `${formatNumber(p.views)} (${p.share}%)`
      })),
      "Os acessos começarão a aparecer aqui conforme visitantes navegam pelo site."
    );

    renderBarList(
      els.trafficSources,
      (trafficSources || []).map((s) => ({
        label: s.source,
        value: s.views,
        display: `${formatNumber(s.views)} (${s.share}%)`
      })),
      "Sem origens registradas neste período."
    );

    const ratingRows = [5, 4, 3, 2, 1].map((star) => {
      const count = Number(ratingDistribution?.[star] || 0);
      return {
        label: `${"★".repeat(star)} (${star} ${star === 1 ? "estrela" : "estrelas"})`,
        value: count,
        display: `${formatNumber(count)} ${count === 1 ? "voto" : "votos"}`
      };
    });
    renderBarList(els.ratingDistribution, ratingRows, "Ainda não há avaliações registradas.");
  };

  /* ========================================================================
     Gestão de Usuários Cadastrados
     ======================================================================== */

  const renderUsersTable = (payload) => {
    if (!payload) return;
    const { users = [], pagination, summary } = payload;

    ["total", "admins", "active", "suspended"].forEach((key) => {
      const el = document.querySelector(`[data-users-stat="${key}"]`);
      if (el) el.textContent = formatNumber(summary?.[key] || 0);
    });

    if (els.usersBadge && summary) {
      els.usersBadge.textContent = formatNumber(summary.total || 0);
    }

    if (els.usersTbody) {
      els.usersTbody.textContent = "";

      if (!users.length) {
        const tr = document.createElement("tr");
        const td = document.createElement("td");
        td.colSpan = 7;
        td.className = "admin-empty-cell";
        td.textContent = "Nenhum usuário encontrado para os filtros aplicados.";
        tr.appendChild(td);
        els.usersTbody.appendChild(tr);
      } else {
        users.forEach((user) => {
          const tr = document.createElement("tr");

          // Col 1: Usuário
          const tdUser = document.createElement("td");
          const cell = document.createElement("div");
          cell.className = "admin-user-cell";
          const avatar = document.createElement("span");
          avatar.className = "admin-user-avatar";
          avatar.textContent = getInitials(user.name);
          const info = document.createElement("div");
          info.className = "admin-user-info";
          const nameEl = document.createElement("strong");
          nameEl.textContent = user.name;
          const emailEl = document.createElement("small");
          emailEl.textContent = user.email;
          info.append(nameEl, emailEl);
          cell.append(avatar, info);
          tdUser.appendChild(cell);

          // Col 2: Perfil
          const tdRole = document.createElement("td");
          const roleBadge = document.createElement("span");
          if (user.isPrimaryAdmin) {
            roleBadge.className = "admin-badge admin-badge-primary-admin";
            roleBadge.textContent = "Admin Principal";
          } else if (user.role === "admin") {
            roleBadge.className = "admin-badge admin-badge-admin";
            roleBadge.textContent = "Admin";
          } else {
            roleBadge.className = "admin-badge admin-badge-user";
            roleBadge.textContent = "Usuário";
          }
          tdRole.appendChild(roleBadge);

          // Col 3: Status
          const tdStatus = document.createElement("td");
          const statusBadge = document.createElement("span");
          statusBadge.className = `admin-badge ${user.status === "active" ? "admin-badge-active" : "admin-badge-suspended"}`;
          statusBadge.textContent = user.status === "active" ? "Ativo" : "Suspenso";
          tdStatus.appendChild(statusBadge);

          // Col 4: Interações
          const tdComments = document.createElement("td");
          tdComments.textContent = `${formatNumber(user.commentsCount)} coment.`;

          // Col 5: Termos
          const tdTerms = document.createElement("td");
          tdTerms.textContent = user.termsVersion || "Aceito";

          // Col 6: Datas
          const tdDates = document.createElement("td");
          const dateStack = document.createElement("div");
          dateStack.className = "admin-date-stack";
          const createdSpan = document.createElement("span");
          createdSpan.textContent = `Cad: ${formatDateTime(user.createdAt)}`;
          const loginSmall = document.createElement("small");
          loginSmall.textContent = `Acesso: ${formatDateTime(user.lastLoginAt)}`;
          dateStack.append(createdSpan, loginSmall);
          tdDates.appendChild(dateStack);

          // Col 7: Ações
          const tdActions = document.createElement("td");
          tdActions.className = "admin-col-actions";
          const actionsWrap = document.createElement("div");
          actionsWrap.className = "admin-row-actions";

          const isSelf = state.user && Number(state.user.id) === Number(user.id);
          if (user.isPrimaryAdmin || isSelf) {
            const tag = document.createElement("span");
            tag.className = "admin-protected-tag";
            tag.textContent = user.isPrimaryAdmin ? "Conta Protegida" : "Sua sessão";
            actionsWrap.appendChild(tag);
          } else {
            const roleBtn = document.createElement("button");
            roleBtn.type = "button";
            roleBtn.className = "admin-action-btn";
            const nextRole = user.role === "admin" ? "user" : "admin";
            roleBtn.textContent = nextRole === "admin" ? "Tornar Admin" : "Remover Admin";
            roleBtn.addEventListener("click", () => handleUserRoleAction(user, nextRole));

            const statusBtn = document.createElement("button");
            statusBtn.type = "button";
            statusBtn.className = "admin-action-btn";
            const nextStatus = user.status === "active" ? "suspended" : "active";
            statusBtn.textContent = nextStatus === "suspended" ? "Suspender" : "Reativar";
            statusBtn.addEventListener("click", () => handleUserStatusAction(user, nextStatus));

            const delBtn = document.createElement("button");
            delBtn.type = "button";
            delBtn.className = "admin-action-btn admin-action-btn-danger";
            delBtn.textContent = "Excluir";
            delBtn.addEventListener("click", () => handleUserDeleteAction(user));

            actionsWrap.append(roleBtn, statusBtn, delBtn);
          }

          tdActions.appendChild(actionsWrap);
          tr.append(tdUser, tdRole, tdStatus, tdComments, tdTerms, tdDates, tdActions);
          els.usersTbody.appendChild(tr);
        });
      }
    }

    if (pagination) {
      if (els.usersPageInfo) {
        els.usersPageInfo.textContent = `Página ${pagination.page} de ${pagination.totalPages} · ${formatNumber(pagination.total)} registros`;
      }
      if (els.usersPrevBtn) els.usersPrevBtn.disabled = pagination.page <= 1;
      if (els.usersNextBtn) els.usersNextBtn.disabled = pagination.page >= pagination.totalPages;
    }
  };

  const handleUserRoleAction = async (user, nextRole) => {
    const title = nextRole === "admin" ? "Promover para Administrador" : "Remover permissão de Administrador";
    const body = nextRole === "admin"
      ? `Conceder acesso administrativo total ao painel para ${user.name} (${user.email})?`
      : `Remover acesso administrativo de ${user.name} (${user.email})?`;

    if (!(await askConfirm(title, body))) return;

    try {
      const data = await apiRequest("admin-users", {
        method: "POST",
        body: JSON.stringify({ action: "update_role", userId: user.id, role: nextRole })
      });
      showToast(data.message || "Perfil atualizado.");
      await Promise.all([loadUsers(), loadAnalytics()]);
    } catch (error) {
      showToast(error.message, true);
    }
  };

  const handleUserStatusAction = async (user, nextStatus) => {
    const title = nextStatus === "suspended" ? "Suspender conta" : "Reativar conta";
    const body = nextStatus === "suspended"
      ? `Suspender o acesso de ${user.name} (${user.email})? O usuário não poderá fazer login até ser reativado.`
      : `Reativar a conta de ${user.name} (${user.email})?`;

    if (!(await askConfirm(title, body))) return;

    try {
      const data = await apiRequest("admin-users", {
        method: "POST",
        body: JSON.stringify({ action: "update_status", userId: user.id, status: nextStatus })
      });
      showToast(data.message || "Status atualizado.");
      await Promise.all([loadUsers(), loadAnalytics()]);
    } catch (error) {
      showToast(error.message, true);
    }
  };

  const handleUserDeleteAction = async (user) => {
    const confirmed = await askConfirm(
      "Excluir usuário permanentemente",
      `Tem certeza que deseja excluir ${user.name} (${user.email})? Esta ação não pode ser desfeita.`,
      "Excluir conta"
    );
    if (!confirmed) return;

    try {
      const data = await apiRequest("admin-users", {
        method: "POST",
        body: JSON.stringify({ action: "delete_user", userId: user.id })
      });
      showToast(data.message || "Usuário excluído.");
      await Promise.all([loadUsers(), loadAnalytics()]);
    } catch (error) {
      showToast(error.message, true);
    }
  };

  const exportUsersCsv = () => {
    const users = state.usersData?.users || [];
    if (!users.length) {
      showToast("Não há usuários listados para exportar.", true);
      return;
    }

    const escapeCsv = (val) => `"${String(val ?? "").replace(/"/g, '""')}"`;
    const headers = ["ID", "Nome", "Email", "Perfil", "Status", "Comentarios", "Termos", "Cadastro", "Ultimo Acesso"];
    const lines = [
      headers.join(","),
      ...users.map((u) => [
        u.id,
        u.name,
        u.email,
        u.isPrimaryAdmin ? "admin_principal" : u.role,
        u.status,
        u.commentsCount,
        u.termsVersion,
        u.createdAt,
        u.lastLoginAt || ""
      ].map(escapeCsv).join(","))
    ];

    const blob = new Blob(["\uFEFF" + lines.join("\n")], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `usuarios-encontreaquitech-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    showToast("CSV de usuários exportado com sucesso.");
  };

  /* ========================================================================
     Configurações do Site
     ======================================================================== */

  const renderSettings = (settings) => {
    if (!settings) return;

    const isMaint = Boolean(settings.maintenanceEnabled);
    if (els.maintenanceBadge) {
      els.maintenanceBadge.textContent = isMaint ? "Em Manutenção (503)" : "Site Online";
      els.maintenanceBadge.classList.toggle("is-maintenance", isMaint);
    }
    if (els.maintenanceToggleBtn) {
      els.maintenanceToggleBtn.textContent = isMaint
        ? "Desativar modo de manutenção"
        : "Ativar modo de manutenção";
    }
    if (els.settingsPhp) {
      els.settingsPhp.textContent = `PHP ${settings.phpVersion}`;
    }

    if (els.settingsTables) {
      els.settingsTables.textContent = "";
      Object.entries(settings.tables || {}).forEach(([table, ok]) => {
        const div = document.createElement("div");
        div.className = "admin-health-item";
        const name = document.createElement("span");
        name.textContent = table;
        const badge = document.createElement("span");
        badge.className = `admin-badge ${ok ? "admin-badge-active" : "admin-badge-suspended"}`;
        badge.textContent = ok ? "OK" : "Ausente";
        div.append(name, badge);
        els.settingsTables.appendChild(div);
      });
    }

    if (els.settingsMeta) {
      els.settingsMeta.textContent = "";
      const entries = [
        ["Site", settings.siteName],
        ["Domínio", settings.domain],
        ["Responsável", settings.responsibleName],
        ["E-mail de Contato", settings.contactEmail],
        ["E-mail de Privacidade", settings.privacyEmail],
        ["Versão Termos / Privacidade", `${settings.termsVersion} / ${settings.privacyVersion}`],
        ["Admins Principais", (settings.primaryAdmins || []).join(", ")]
      ];
      entries.forEach(([label, value]) => {
        const wrap = document.createElement("div");
        wrap.className = "admin-meta-item";
        const dt = document.createElement("dt");
        dt.textContent = label;
        const dd = document.createElement("dd");
        dd.textContent = value || "-";
        wrap.append(dt, dd);
        els.settingsMeta.appendChild(wrap);
      });
    }
  };

  /* ========================================================================
     Carregamento de Dados & Eventos
     ======================================================================== */

  const loadAnalytics = async () => {
    const data = await apiRequest(`admin-analytics?days=${state.periodDays}`);
    state.analytics = data.analytics;
    renderAnalytics(state.analytics);
  };

  const loadUsers = async () => {
    const params = new URLSearchParams({
      q: state.usersQuery.q,
      role: state.usersQuery.role,
      status: state.usersQuery.status,
      page: String(state.usersQuery.page),
      perPage: String(state.usersQuery.perPage)
    });
    const data = await apiRequest(`admin-users?${params.toString()}`);
    state.usersData = data;
    renderUsersTable(data);
  };

  const loadSettings = async () => {
    const data = await apiRequest("admin-settings");
    state.settings = data.settings;
    renderSettings(state.settings);
  };

  const bootstrapAdmin = async () => {
    try {
      const session = await apiRequest("session");
      state.csrfToken = session.csrfToken || "";
      state.user = session.user || null;

      if (!state.user) {
        setGateState(
          "Acesso restrito ao Administrador",
          "Entre com sua conta administrativa (paulogayo@proton.me) para visualizar analytics, gerenciar usuários e configurar o site.",
          true
        );
        return;
      }

      if (!state.user.isAdmin) {
        setGateState(
          "Permissão insuficiente",
          `A conta ${state.user.email} não possui perfil administrativo no Encontre Aqui Tech.`,
          true
        );
        return;
      }

      showAdminApp();
      await Promise.all([loadAnalytics(), loadUsers(), loadSettings()]);
    } catch (error) {
      if (error.status === 401 || error.status === 403) {
        setGateState("Acesso não autorizado", error.message, true);
      } else {
        setGateState(
          "Conexão com o backend indisponível",
          "O Painel Admin requer o site rodando com PHP e MySQL ativos (Hostinger ou servidor PHP local).",
          true
        );
      }
    }
  };

  // Troca de abas
  els.tabs.forEach((tab) => {
    tab.addEventListener("click", () => {
      const target = tab.dataset.adminTab;
      state.activeTab = target;
      els.tabs.forEach((t) => {
        const active = t.dataset.adminTab === target;
        t.classList.toggle("is-active", active);
        t.setAttribute("aria-selected", String(active));
      });
      els.panels.forEach((panel) => {
        panel.hidden = panel.dataset.adminPanel !== target;
      });
      if (target === "analytics" && state.analytics) {
        window.requestAnimationFrame(() => renderAnalytics(state.analytics));
      }
    });
  });

  // Seletor de período
  els.periodButtons.forEach((btn) => {
    btn.addEventListener("click", async () => {
      const days = Number(btn.dataset.period || 30);
      if (days === state.periodDays) return;
      state.periodDays = days;
      els.periodButtons.forEach((b) => {
        const active = Number(b.dataset.period) === days;
        b.classList.toggle("is-active", active);
        b.setAttribute("aria-pressed", String(active));
      });
      try {
        await loadAnalytics();
      } catch (error) {
        showToast(error.message, true);
      }
    });
  });

  // Botão atualizar
  els.refreshBtn?.addEventListener("click", async () => {
    els.refreshBtn.disabled = true;
    try {
      await Promise.all([loadAnalytics(), loadUsers(), loadSettings()]);
      showToast("Dados atualizados em tempo real.");
    } catch (error) {
      showToast(error.message, true);
    } finally {
      els.refreshBtn.disabled = false;
    }
  });

  // Filtros e busca de usuários
  let searchTimer = null;
  els.usersSearch?.addEventListener("input", () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(async () => {
      state.usersQuery.q = els.usersSearch.value.trim();
      state.usersQuery.page = 1;
      try {
        await loadUsers();
      } catch (error) {
        showToast(error.message, true);
      }
    }, 260);
  });

  els.usersRoleFilter?.addEventListener("change", async () => {
    state.usersQuery.role = els.usersRoleFilter.value;
    state.usersQuery.page = 1;
    await loadUsers().catch((e) => showToast(e.message, true));
  });

  els.usersStatusFilter?.addEventListener("change", async () => {
    state.usersQuery.status = els.usersStatusFilter.value;
    state.usersQuery.page = 1;
    await loadUsers().catch((e) => showToast(e.message, true));
  });

  els.usersPrevBtn?.addEventListener("click", async () => {
    if (state.usersQuery.page <= 1) return;
    state.usersQuery.page -= 1;
    await loadUsers().catch((e) => showToast(e.message, true));
  });

  els.usersNextBtn?.addEventListener("click", async () => {
    const totalPages = state.usersData?.pagination?.totalPages || 1;
    if (state.usersQuery.page >= totalPages) return;
    state.usersQuery.page += 1;
    await loadUsers().catch((e) => showToast(e.message, true));
  });

  els.usersExportBtn?.addEventListener("click", exportUsersCsv);

  // Toggle Modo de Manutenção
  els.maintenanceToggleBtn?.addEventListener("click", async () => {
    const nextEnabled = !Boolean(state.settings?.maintenanceEnabled);
    const title = nextEnabled ? "Ativar Modo de Manutenção" : "Desativar Modo de Manutenção";
    const body = nextEnabled
      ? "O site exibirá a página de manutenção (HTTP 503) para todos os visitantes nas rotas públicas. Deseja continuar?"
      : "O site voltará a ficar acessível normalmente para todos os visitantes. Confirmar?";

    if (!(await askConfirm(title, body))) return;

    try {
      const data = await apiRequest("admin-settings", {
        method: "POST",
        body: JSON.stringify({ action: "toggle_maintenance", enabled: nextEnabled })
      });
      showToast(data.message || "Modo de manutenção atualizado.");
      await loadSettings();
    } catch (error) {
      showToast(error.message, true);
    }
  });

  // Redimensiona gráficos suavemente ao alterar janela
  let resizeTimer = null;
  window.addEventListener("resize", () => {
    if (state.activeTab !== "analytics" || !state.analytics) return;
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => renderAnalytics(state.analytics), 140);
  });

  // Sincroniza automaticamente quando o admin faz login/logout pelo modal auth.js
  window.addEventListener("eat:auth-changed", (event) => {
    const detail = event.detail || {};
    const prevId = state.user?.id || null;
    const nextId = detail.user?.id || null;
    const prevAdmin = Boolean(state.user?.isAdmin);
    const nextAdmin = Boolean(detail.user?.isAdmin);

    if (detail.csrfToken) {
      state.csrfToken = detail.csrfToken;
    }

    if (prevId !== nextId || prevAdmin !== nextAdmin) {
      bootstrapAdmin();
    }
  });

  bootstrapAdmin();
})();
