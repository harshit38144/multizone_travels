(function () {
  var root = document.body;
  if (!root || !root.classList.contains('mz-cc')) return;

  function openModule(path, title) {
    try {
      var host = window.parent && window.parent !== window ? window.parent : window;
      if (host.MZTabWorkspace && typeof host.MZTabWorkspace.open === 'function') {
        host.MZTabWorkspace.open(path, title, { pushHistory: true });
        return;
      }
    } catch (err) {}
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'mz-tabs-open', path: path, title: title }, '*');
      return;
    }
    window.location.href = path;
  }

  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-mz-cc-tab]');
    if (!link) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    openModule(link.getAttribute('href'), link.getAttribute('data-mz-cc-title') || link.textContent.trim());
  });

  function reveal() {
    root.classList.remove('is-loading');
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', reveal);
  } else {
    reveal();
  }

  var payload = window.MZ_CC_CHARTS || {};
  var started = {};

  function hasValues(values) {
    return Array.isArray(values) && values.some(function (value) { return Number(value) > 0; });
  }

  function markReady(canvas) {
    var wrap = canvas.closest('.mz-cc-chart');
    if (!wrap) return;
    var wait = wrap.querySelector('.mz-cc-chart-wait');
    if (wait) wait.hidden = true;
  }

  function draw(id) {
    if (started[id] || typeof Chart === 'undefined') return;
    var canvas = document.getElementById(id);
    if (!canvas) return;
    started[id] = true;
    var labels = payload.labels || [];
    var grid = 'rgba(148, 163, 184, 0.18)';
    var tick = '#64748b';
    var common = {
      responsive: true,
      maintainAspectRatio: false,
      legend: { display: true, position: 'bottom', labels: { boxWidth: 10, fontSize: 11, fontColor: tick } },
      tooltips: { mode: 'index', intersect: false }
    };

    if (id === 'mzCcLeadQuoteChart') {
      new Chart(canvas, {
        type: 'line',
        data: {
          labels: labels,
          datasets: [
            { label: 'Leads', data: payload.leads || [], borderColor: '#2563eb', backgroundColor: 'rgba(37, 99, 235, 0.12)', fill: true, lineTension: 0.35, pointRadius: 2 },
            { label: 'Quotations', data: payload.quotations || [], borderColor: '#0f766e', backgroundColor: 'rgba(15, 118, 110, 0.1)', fill: true, lineTension: 0.35, pointRadius: 2 }
          ]
        },
        options: Object.assign({}, common, {
          scales: {
            xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }],
            yAxes: [{ ticks: { beginAtZero: true, precision: 0, fontSize: 10, fontColor: tick }, gridLines: { color: grid } }]
          }
        })
      });
    } else if (id === 'mzCcConversionChart') {
      new Chart(canvas, {
        type: 'line',
        data: {
          labels: labels,
          datasets: [{ label: 'Conversion %', data: payload.conversion || [], borderColor: '#c1121f', backgroundColor: 'rgba(193, 18, 31, 0.1)', fill: true, lineTension: 0.35, pointRadius: 2 }]
        },
        options: Object.assign({}, common, {
          scales: {
            xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }],
            yAxes: [{ ticks: { beginAtZero: true, fontSize: 10, fontColor: tick, callback: function (value) { return value + '%'; } }, gridLines: { color: grid } }]
          }
        })
      });
    } else if (id === 'mzCcConfirmedChart') {
      new Chart(canvas, {
        type: 'bar',
        data: {
          labels: labels,
          datasets: [{ label: 'Confirmed tours', data: payload.confirmed || [], backgroundColor: 'rgba(21, 128, 61, 0.78)', maxBarThickness: 18 }]
        },
        options: Object.assign({}, common, {
          legend: { display: false },
          scales: {
            xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }],
            yAxes: [{ ticks: { beginAtZero: true, precision: 0, fontSize: 10, fontColor: tick }, gridLines: { color: grid } }]
          }
        })
      });
    } else if (id === 'mzCcMoneyChart') {
      new Chart(canvas, {
        type: 'line',
        data: {
          labels: labels,
          datasets: [
            { label: 'Revenue', data: payload.revenue || [], borderColor: '#0f766e', backgroundColor: 'rgba(15, 118, 110, 0.12)', fill: true, lineTension: 0.35, pointRadius: 2 },
            { label: 'Supplier payments', data: payload.expenses || [], borderColor: '#c2410c', backgroundColor: 'rgba(194, 65, 12, 0.08)', fill: true, lineTension: 0.35, pointRadius: 2 }
          ]
        },
        options: Object.assign({}, common, {
          scales: {
            xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }],
            yAxes: [{ ticks: { beginAtZero: true, fontSize: 10, fontColor: tick }, gridLines: { color: grid } }]
          }
        })
      });
    } else if (id === 'mzCcDestChart') {
      new Chart(canvas, {
        type: 'horizontalBar',
        data: {
          labels: payload.destLabels || [],
          datasets: [{ label: 'Queries', data: payload.destValues || [], backgroundColor: 'rgba(37, 99, 235, 0.78)', maxBarThickness: 14 }]
        },
        options: Object.assign({}, common, {
          legend: { display: false },
          scales: {
            xAxes: [{ ticks: { beginAtZero: true, precision: 0, fontSize: 10, fontColor: tick }, gridLines: { color: grid } }],
            yAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }]
          }
        })
      });
    } else if (id === 'mzCcSourceChart') {
      var sourceChart = new Chart(canvas, {
        type: 'doughnut',
        data: {
          labels: payload.sourceLabels || [],
          datasets: [{ data: payload.sourceValues || [], backgroundColor: ['#2563eb', '#0f766e', '#c2410c', '#6d28d9', '#c1121f', '#64748b', '#0891b2', '#ca8a04'], borderWidth: 0 }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          aspectRatio: 1,
          cutoutPercentage: 68,
          legend: { display: false },
          tooltips: {
            callbacks: {
              label: function (tooltipItem, data) {
                var value = Number(data.datasets[0].data[tooltipItem.index] || 0);
                var total = data.datasets[0].data.reduce(function (sum, item) { return sum + Number(item || 0); }, 0);
                var pct = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                return data.labels[tooltipItem.index] + ': ' + value + ' (' + pct + '%)';
              }
            }
          }
        }
      });
      var sourcePlot = canvas.closest('.mz-cc-source-plot');
      if (sourcePlot && 'ResizeObserver' in window) {
        var sourceTimer = 0;
        var sourceObserver = new ResizeObserver(function () {
          window.clearTimeout(sourceTimer);
          sourceTimer = window.setTimeout(function () {
            sourceChart.resize();
          }, 60);
        });
        sourceObserver.observe(sourcePlot);
      }
    } else if (id === 'mzCcScopeChart') {
      new Chart(canvas, {
        type: 'doughnut',
        data: {
          labels: ['Domestic', 'International', 'Unspecified'],
          datasets: [{
            data: [payload.domestic || 0, payload.international || 0, payload.unspecified || 0],
            backgroundColor: ['#2563eb', '#c2410c', '#64748b'],
            borderWidth: 2,
            borderColor: document.documentElement.getAttribute('data-theme') === 'dark' ? '#22252d' : '#ffffff'
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          aspectRatio: 1,
          cutoutPercentage: 72,
          legend: { display: false },
          tooltips: {
            callbacks: {
              label: function (tooltipItem, data) {
                var value = Number(data.datasets[0].data[tooltipItem.index] || 0);
                var total = data.datasets[0].data.reduce(function (sum, item) { return sum + Number(item || 0); }, 0);
                var pct = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                return data.labels[tooltipItem.index] + ': ' + value + ' (' + pct + '%)';
              }
            }
          }
        }
      });
    } else if (id === 'serviceMixChart' && hasValues(payload.serviceValues)) {
      new Chart(canvas, {
        type: 'doughnut',
        data: {
          labels: payload.serviceLabels || [],
          datasets: [{ data: payload.serviceValues || [], backgroundColor: ['#3b82f6', '#22c55e', '#14b8a6', '#f97316', '#8b5cf6', '#64748b', '#ec4899', '#eab308'], borderWidth: 0 }]
        },
        options: { cutoutPercentage: 72, legend: { display: false } }
      });
    } else if (id === 'monthlyTrendChart') {
      new Chart(canvas, {
        type: 'bar',
        data: {
          labels: payload.trendLabels || [],
          datasets: [
            { label: 'Total Queries', data: payload.trendTotal || [], backgroundColor: '#cbd5e1', maxBarThickness: 16 },
            { label: 'Won Queries', data: payload.trendWon || [], backgroundColor: '#22c55e', maxBarThickness: 16 }
          ]
        },
        options: Object.assign({}, common, {
          scales: {
            xAxes: [{ gridLines: { display: false }, ticks: { fontSize: 10, fontColor: tick } }],
            yAxes: [{ ticks: { beginAtZero: true, precision: 0, fontSize: 10, fontColor: tick }, gridLines: { color: grid } }]
          }
        })
      });
    } else if (id === 'invoiceStatusChart') {
      new Chart(canvas, {
        type: 'doughnut',
        data: {
          labels: ['Paid', 'Unpaid', 'Other'],
          datasets: [{ data: payload.invoice || [0, 0, 0], backgroundColor: ['#3b82f6', '#22c55e', '#14b8a6'], borderWidth: 0 }]
        },
        options: { cutoutPercentage: 72, legend: { display: false } }
      });
    }
    markReady(canvas);
  }

  function watch(id) {
    var canvas = document.getElementById(id);
    if (!canvas) return;
    if (!('IntersectionObserver' in window)) {
      draw(id);
      return;
    }
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        draw(id);
        observer.disconnect();
      });
    }, { rootMargin: '80px 0px' });
    observer.observe(canvas);
  }

  [
    'mzCcLeadQuoteChart',
    'mzCcConversionChart',
    'mzCcConfirmedChart',
    'mzCcMoneyChart',
    'mzCcDestChart',
    'mzCcSourceChart',
    'mzCcScopeChart',
    'serviceMixChart',
    'monthlyTrendChart',
    'invoiceStatusChart'
  ].forEach(watch);

  var mapCard = document.getElementById('mzUpcomingToursMap');
  if (mapCard && 'ResizeObserver' in window) {
    var timer = 0;
    var observer = new ResizeObserver(function () {
      window.clearTimeout(timer);
      timer = window.setTimeout(function () {
        window.dispatchEvent(new Event('resize'));
      }, 80);
    });
    observer.observe(mapCard);
  }
})();
