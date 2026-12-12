/* Native canvas and Stripe read the same design tokens as Twig/SVG. No chart library added. */
export function chartTheme(element = document.documentElement) {
    const style = getComputedStyle(element);
    const read = (name, fallback) => style.getPropertyValue(`--app-${name}`).trim() || fallback;
    return {
        colors: ['info', 'purple', 'success', 'warning', 'primary', 'neutral'].map((name) => read(name, '#59667b')),
        text: read('text', '#242d3d'), secondary: read('text-secondary', '#59667b'),
        border: read('border', '#e1e5ec'), primary: read('primary', '#ce1738'),
        danger: read('danger', '#b52638'), font: read('font-family', 'system-ui, sans-serif'),
        radius: 5, labelSize: 11, valueSize: 12, duration: 240,
        reducedMotion: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false,
    };
}

export const chartFormats = {
    number: (value) => new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 2}).format(value),
    currency: (value) => new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'}).format(value),
    date: (value) => new Intl.DateTimeFormat('fr-FR').format(new Date(value)),
};

export function chartScale(values) {
    const maximum = Math.max(0, ...values.filter(Number.isFinite));
    const magnitude = 10 ** Math.floor(Math.log10(Math.max(1, maximum)));
    const step = Math.max(1, Math.ceil(maximum / magnitude / 4) * magnitude);
    return {maximum: Math.max(4, Math.ceil(maximum / step) * step), step};
}

export function drawBarChart(canvas, {labels, data, colors, xAxisTitle, yAxisTitle, scaleMax = null, wrapLabels = false}) {
    const theme = chartTheme(canvas);
    const bounds = canvas.getBoundingClientRect();
    const width = Math.max(Math.floor(bounds.width), 220);
    const height = Math.max(Math.floor(bounds.height), 180);
    const ratio = window.devicePixelRatio || 1;
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    const context = canvas.getContext('2d');
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    context.clearRect(0, 0, width, height);
    const margin = {top: 20, right: 12, bottom: wrapLabels ? 62 : 44, left: 44};
    const plotWidth = width - margin.left - margin.right;
    const plotHeight = height - margin.top - margin.bottom;
    const scale = chartScale([...data, scaleMax ?? 0]);
    const ticks = Math.max(1, Math.round(scale.maximum / scale.step));
    context.font = `${theme.labelSize}px ${theme.font}`;
    context.textAlign = 'right';
    context.fillStyle = theme.secondary;
    context.strokeStyle = theme.border;
    context.lineWidth = 1;
    for (let tick = 0; tick <= ticks; tick++) {
        const y = margin.top + plotHeight * (1 - tick / ticks);
        context.beginPath(); context.moveTo(margin.left, y); context.lineTo(width - margin.right, y); context.stroke();
        context.fillText(chartFormats.number(scale.maximum * tick / ticks), margin.left - 8, y + 4);
    }
    context.save(); context.translate(12, margin.top + plotHeight / 2); context.rotate(-Math.PI / 2);
    context.textAlign = 'center'; context.fillText(yAxisTitle, 0, 0); context.restore();
    const slot = plotWidth / Math.max(1, labels.length);
    const barWidth = Math.max(2, Math.min(56, slot * .65));
    context.textAlign = 'center';
    labels.forEach((label, index) => {
        const value = Math.max(0, Number(data[index]) || 0);
        const barHeight = plotHeight * value / scale.maximum;
        const x = margin.left + slot * (index + .5);
        const y = margin.top + plotHeight - barHeight;
        context.fillStyle = colors?.[index] || theme.colors[index % theme.colors.length];
        if (barHeight > 0) {
            context.beginPath();
            const radius = Math.min(theme.radius, barHeight / 2, barWidth / 2);
            context.roundRect(x - barWidth / 2, y, barWidth, barHeight, [radius, radius, 0, 0]);
            context.fill();
        }
        context.fillStyle = theme.text; context.font = `500 ${theme.valueSize}px ${theme.font}`;
        context.fillText(chartFormats.number(Math.round(value)), x, Math.max(margin.top - 5, y - 6));
        context.fillStyle = theme.secondary; context.font = `${theme.labelSize}px ${theme.font}`;
        const text = String(label);
        const maxLength = Math.max(5, Math.floor(slot / 6));
        const lines = wrapLabels && text.length > maxLength ? [text.slice(0, maxLength), text.slice(maxLength, maxLength * 2)] : [text];
        lines.forEach((line, i) => context.fillText(line.length > maxLength ? `${line.slice(0, maxLength - 1)}…` : line, x, margin.top + plotHeight + 18 + i * 13));
    });
    context.fillStyle = theme.secondary; context.font = `${theme.labelSize}px ${theme.font}`;
    context.fillText(xAxisTitle, margin.left + plotWidth / 2, height - 5);
    canvas.setAttribute('aria-label', `${yAxisTitle} : ${labels.map((label, index) => `${label} : ${chartFormats.number(data[index] || 0)}`).join(' ; ')}`);
}

export function paymentAppearance() {
    const theme = chartTheme();
    return {theme: 'stripe', variables: {
        colorPrimary: theme.primary, colorText: theme.text, colorDanger: theme.danger,
        colorTextSecondary: theme.secondary, fontFamily: theme.font, fontSizeBase: '16px', borderRadius: '8px', spacingUnit: '4px',
    }, rules: {'.Input': {borderColor: theme.border, boxShadow: 'none'}, '.Input:focus': {borderColor: theme.primary}, '.Label': {color: theme.secondary, fontSize: '13px', fontWeight: '500'}}};
}
