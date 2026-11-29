(() => {
    const weightCanvas = document.getElementById('weightChart');
    const weightData = window.MyWeightChartData;

    if (weightCanvas && weightData && Array.isArray(weightData.weights) && weightData.weights.length && window.Chart) {
        const weights = weightData.weights.map(Number);
        const minWeight = Math.min(...weights);
        const maxWeight = Math.max(...weights);
        const padding = Math.max((maxWeight - minWeight) * 0.25, 1.5);
        new Chart(weightCanvas, {
            type: 'line',
            data: { labels: weightData.labels || [], datasets: [{
                label: 'Weight', data: weights, borderColor: '#43bba5',
                backgroundColor: 'rgba(118, 215, 196, 0.16)', borderWidth: 3,
                pointRadius: 4, pointHoverRadius: 6, pointBackgroundColor: '#fff',
                pointBorderColor: '#43bba5', pointBorderWidth: 2, fill: true, tension: 0.35
            }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { display: false }, tooltip: {
                    backgroundColor: '#34495E', padding: 12, displayColors: false,
                    callbacks: { label: context => `${Number(context.parsed.y).toFixed(1)} kg` }
                } },
                scales: {
                    y: { min: Math.max(0, Math.floor(minWeight - padding)), max: Math.ceil(maxWeight + padding),
                        title: { display: true, text: 'Weight (kg)', color: '#7f9099' },
                        ticks: { color: '#91a0a7', callback: value => `${value} kg` },
                        grid: { color: '#edf3f2', drawBorder: false } },
                    x: { ticks: { color: '#91a0a7', maxRotation: 0 }, grid: { display: false } }
                }
            }
        });
    }

    const calorieCanvas = document.getElementById('calorieChart');
    const calorieData = window.MyWeightCalorieData;
    const periodSelect = document.getElementById('caloriePeriod');
    const greenInput = document.getElementById('greenLimit');
    const yellowInput = document.getElementById('yellowLimit');
    const applyButton = document.getElementById('saveCalorieLimits');
    const message = document.getElementById('calorieChartMessage');
    if (!calorieCanvas || !calorieData || !window.Chart) return;

    const daily = new Map();
    (calorieData.dates || []).forEach((date, index) => daily.set(date, Number(calorieData.totals[index] || 0)));
    let calorieChart;
    const today = new Date();
    const dateKey = date => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
    const startOfWeek = date => { const d = new Date(date); d.setHours(0,0,0,0); d.setDate(d.getDate() - ((d.getDay()+6)%7)); return d; };
    const limitsKey = 'myweight-calorie-chart-limits';

    try {
        const saved = JSON.parse(localStorage.getItem(limitsKey) || '{}');
        if (Number.isFinite(saved.green) && saved.green > 0) greenInput.value = saved.green;
        if (Number.isFinite(saved.yellow) && saved.yellow > 0) yellowInput.value = saved.yellow;
    } catch (_) {}

    function getLimits() {
        const green = Number(greenInput.value);
        const yellow = Number(yellowInput.value);
        if (!Number.isFinite(green) || !Number.isFinite(yellow) || green <= 0 || yellow <= green) return null;
        return { green, yellow };
    }

    function buildSeries(period) {
        const labels = [], values = [];
        if (period === 'daily') {
            for (let offset = 29; offset >= 0; offset--) {
                const date = new Date(today); date.setDate(today.getDate() - offset);
                const key = dateKey(date); labels.push(date.toLocaleDateString(undefined,{month:'short',day:'numeric'})); values.push(daily.get(key) || 0);
            }
        } else if (period === 'weekly') {
            const thisMonday = startOfWeek(today);
            for (let offset = 11; offset >= 0; offset--) {
                const start = new Date(thisMonday); start.setDate(thisMonday.getDate() - offset*7);
                let total = 0;
                for (let day = 0; day < 7; day++) { const date = new Date(start); date.setDate(start.getDate()+day); total += daily.get(dateKey(date)) || 0; }
                labels.push(start.toLocaleDateString(undefined,{month:'short',day:'numeric'})); values.push(total / 7);
            }
        } else {
            for (let offset = 11; offset >= 0; offset--) {
                const first = new Date(today.getFullYear(), today.getMonth()-offset, 1);
                const days = new Date(first.getFullYear(), first.getMonth()+1, 0).getDate();
                let total = 0;
                for (let day = 1; day <= days; day++) { const date = new Date(first.getFullYear(),first.getMonth(),day); total += daily.get(dateKey(date)) || 0; }
                labels.push(first.toLocaleDateString(undefined,{month:'short',year:'2-digit'})); values.push(total / days);
            }
        }
        return { labels, values };
    }

    function render() {
        const limits = getLimits();
        if (!limits) {
            message.textContent = 'Please enter valid limits. The yellow limit must be higher than the green limit.';
            message.classList.add('error-text');
            return;
        }
        message.classList.remove('error-text');
        const series = buildSeries(periodSelect.value);
        const hasEntries = series.values.some(value => value > 0);
        message.textContent = hasEntries
            ? (periodSelect.value === 'daily' ? 'Bars show total calories logged per day.' : 'Bars show average calories per day for each selected week or month.')
            : 'No calorie entries in this period yet. Add meals to see your chart.';
        const colors = series.values.map(value => value > limits.yellow ? '#df6c64' : value > limits.green ? '#e9b84d' : '#35ad83');
        if (calorieChart) calorieChart.destroy();
        calorieChart = new Chart(calorieCanvas, {
            type: 'bar',
            data: { labels: series.labels, datasets: [{ label: 'Calories per day', data: series.values,
                backgroundColor: colors, borderRadius: 6, borderSkipped: false, maxBarThickness: 28 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: { backgroundColor:'#34495E', padding:11,
                    callbacks: { label: context => `${Math.round(context.parsed.y).toLocaleString()} kcal / day` } } },
                scales: {
                    y: { beginAtZero: true, title: { display:true, text:'Average calories per day (kcal)', color:'#7f9099' },
                        ticks: { color:'#91a0a7', callback:value => `${Number(value).toLocaleString()}` }, grid:{color:'#edf3f2'} },
                    x: { ticks:{color:'#91a0a7',maxRotation:0,autoSkip:true,maxTicksLimit:periodSelect.value==='daily'?10:12}, grid:{display:false} }
                }
            }
        });
    }

    applyButton?.addEventListener('click', () => {
        const limits = getLimits();
        if (!limits) { render(); return; }
        try { localStorage.setItem(limitsKey, JSON.stringify(limits)); } catch (_) {}
        render();
    });
    periodSelect?.addEventListener('change', render);
    render();
})();
