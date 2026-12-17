(() => {
    const form = document.getElementById('email-form');
    if (!form) return;
    const html = document.getElementById('email-html');
    const frame = document.getElementById('email-frame');
    const visual = document.getElementById('email-visual');
    const examples = JSON.parse(document.getElementById('email-examples').textContent);
    const escape = value => String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const preview = () => {
        const body = html.value.replace(/{{\s*([a-z_]+)\s*}}/g, (all, key) => escape(examples[key] ?? all));
        const logo = document.getElementById('email-logo').value;
        const footer = document.getElementById('email-footer').value;
        const brand = /^https:\/\//i.test(logo) ? '<img width="140" src="' + escape(logo) + '">' : 'SYM BOOST';
        frame.srcdoc = '<meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https:; style-src \'unsafe-inline\'"><body style="font:16px Arial;color:#222;padding:16px"><div style="max-width:620px;margin:auto;border:1px solid #ddd;padding:24px"><div style="color:#c81032;font-weight:bold;font-size:22px;border-bottom:1px solid #ddd;padding-bottom:16px">' + brand + '</div>' + body + '<div style="border-top:1px solid #ddd;padding-top:16px;color:#686b72">' + escape(footer) + '</div></div>';
    };
    document.getElementById('email-logo').addEventListener('input', preview);
    document.getElementById('email-footer').addEventListener('input', preview);
    // Load only inert markup into the editable document. The server validates again.
    const loadVisual = () => {
        const doc = new DOMParser().parseFromString(html.value, 'text/html');
        const tags = new Set('P DIV SPAN H1 H2 H3 H4 STRONG B EM I U BR HR A IMG UL OL LI TABLE THEAD TBODY TR TD TH'.split(' '));
        doc.body.querySelectorAll('*').forEach(node => {
            if (!tags.has(node.tagName)) { node.remove(); return; }
            [...node.attributes].forEach(attr => {
                const name = attr.name.toLowerCase(), value = attr.value.trim();
                let ok = ['alt','width','height','colspan','rowspan','align','role','cellpadding','cellspacing','border'].includes(name);
                if (name === 'href' && node.tagName === 'A') ok = /^(https?:\/\/[^\s]+|{{\s*lien\s*}})$/i.test(value);
                if (name === 'src' && node.tagName === 'IMG') ok = /^https:\/\/[^\s]+$/i.test(value);
                if (name === 'style') ok = value.split(';').every(rule => !rule.trim() || /^\s*(color|background-color|font-size|font-weight|font-family|text-align|padding|margin|border|border-radius|line-height|width|height|text-decoration)\s*:\s*[a-z0-9#.,% pxremt-]+\s*$/i.test(rule));
                if (!ok) node.removeAttribute(name);
            });
        });
        visual.innerHTML = doc.body.innerHTML;
    };
    const sync = () => {
        visual.querySelectorAll('font').forEach(font => {
            const span = document.createElement('span');
            if (font.color) span.style.color = font.color;
            if (font.size) span.style.fontSize = ({2:'13px',3:'16px',5:'24px'})[font.size] || '16px';
            span.innerHTML = font.innerHTML; font.replaceWith(span);
        });
        html.value = visual.innerHTML; preview();
    };
    visual.addEventListener('input', sync);
    visual.addEventListener('paste', event => {
        event.preventDefault(); document.execCommand('insertText', false, event.clipboardData.getData('text/plain')); sync();
    });
    html.addEventListener('input', () => { loadVisual(); preview(); });
    document.querySelector('[data-source]').addEventListener('click', () => {
        html.hidden = !html.hidden; visual.hidden = !html.hidden;
        if (html.hidden) loadVisual();
    });
    html.hidden = true;
    html.required = false;
    document.querySelectorAll('[data-command], [data-color], [data-font-size], [data-image]').forEach(control => {
        const run = () => {
            visual.focus();
            if (control.hasAttribute('data-image')) {
                const url = window.prompt('URL HTTPS de l’image');
                if (url && /^https:\/\//i.test(url)) document.execCommand('insertImage', false, url);
            } else if (control.dataset.color !== undefined) document.execCommand('foreColor', false, control.value);
            else if (control.hasAttribute('data-font-size')) document.execCommand('fontSize', false, control.value);
            else document.execCommand(control.dataset.command);
            sync();
        };
        control.addEventListener(control.matches('input,select') ? 'change' : 'click', run);
    });
    document.getElementById('email-filter').addEventListener('input', event => {
        const query = event.target.value.toLowerCase();
        document.querySelectorAll('[data-email-item]').forEach(item => item.hidden = !item.dataset.emailItem.includes(query));
    });
    document.querySelectorAll('[data-variable], [data-tag], [data-size]').forEach(button => button.addEventListener('click', () => {
        if (button.dataset.size) { frame.classList.toggle('mobile', button.dataset.size === 'mobile'); return; }
        if (html.hidden) {
            visual.focus();
            const tag = button.dataset.tag;
            if (button.dataset.variable) document.execCommand('insertText', false, '{{ ' + button.dataset.variable + ' }}');
            else if (tag === 'hr') document.execCommand('insertHorizontalRule');
            else if (tag === 'a') {
                const url = window.prompt('URL HTTPS ou variable du lien');
                if (url && /^(https?:\/\/|{{\s*[a-z_]+\s*}}$)/i.test(url)) document.execCommand('createLink', false, url);
            } else if (tag === 'table') document.execCommand('insertHTML', false, '<table><tr><td>Cellule</td></tr></table>');
            else document.execCommand('formatBlock', false, tag);
            sync(); return;
        }
        html.focus();
        const selection = html.value.slice(html.selectionStart, html.selectionEnd);
        let insertion = '';
        if (button.dataset.variable) insertion = '{{ ' + button.dataset.variable + ' }}';
        else {
            const tag = button.dataset.tag;
            insertion = tag === 'hr' ? '<hr>' : tag === 'a' ? '<a href="https://example.com">' + (selection || 'Lien') + '</a>' : tag === 'table' ? '<table><tr><td>' + selection + '</td></tr></table>' : '<' + tag + '>' + selection + '</' + tag + '>';
        }
        html.setRangeText(insertion, html.selectionStart, html.selectionEnd, 'end'); preview();
    }));
    loadVisual(); preview();
})();
