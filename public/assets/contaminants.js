/* Pages /schadstoffe: search and groups of the overview, check of an own measured value. */
(function () {
  const en = document.documentElement.lang === 'en';

  const tools = document.querySelector('[data-cont-list]');
  if (tools) {
    const search = tools.querySelector('[data-search]');
    const buttons = [...tools.querySelectorAll('button[data-group]')];
    const cards = [...document.querySelectorAll('.cont-card')];
    const empty = document.querySelector('[data-empty]');
    let group = '';
    const show = () => {
      const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
      let n = 0;
      cards.forEach((card) => {
        const hit = (!group || card.dataset.group === group) && words.every((w) => card.dataset.words.includes(w));
        card.hidden = !hit;
        if (hit) n++;
      });
      empty.hidden = n > 0;
    };
    search.addEventListener('input', () => {
      if (search.value && group) pick('');
      show();
    });
    const pick = (value) => {
      group = value;
      buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.group === group)));
    };
    buttons.forEach((b) => b.addEventListener('click', () => { pick(b.dataset.group); show(); }));
  }

  document.querySelectorAll('[data-cont-check]').forEach((box) => {
    const values = JSON.parse(box.dataset.values);
    const key = box.querySelector('[data-key]');
    const value = box.querySelector('[data-value]');
    const unit = box.querySelector('[data-unit]');
    const result = box.querySelector('[data-result]');
    const update = () => {
      const [name, limit, label] = values[key ? key.value : Object.keys(values)[0]];
      const text = value.value.trim().replace(',', '.');
      const less = text.startsWith('<');
      const number = Number(text.replace(/^<\s*/, ''));
      result.hidden = text === '';
      if (text === '') return;
      if (!/\d/.test(text) || !Number.isFinite(number) || number < 0) {
        result.className = 'cont-check-result';
        result.textContent = en ? 'Please enter a number.' : 'Bitte eine Zahl eingeben.';
        return;
      }
      // rounded: 10 µg/l is exactly the limit of 0.010 mg/l, not a hair above it
      const share = Number((number * Number(unit.value) / limit).toPrecision(9));
      // "< 5": below what the laboratory can measure; it only tells something if that is within the limit
      const state = share > 1 ? (less ? 'open' : 'over') : (share > 0.5 && !less ? 'near' : 'ok');
      const percent = (share * 100).toLocaleString(en ? 'en' : 'de', { maximumFractionDigits: share < 0.1 ? 1 : 0 });
      const texts = en ? {
        ok: `${name}: well within the value.`, near: `${name}: within the value, but more than half of it.`,
        over: `${name}: above the value. Ask your supplier or the health office and have the measurement confirmed.`,
        open: `${name}: the test was not sensitive enough to compare it with the value.`,
      } : {
        ok: `${name}: deutlich unter dem Wert.`, near: `${name}: eingehalten, aber mehr als die Hälfte des Werts.`,
        over: `${name}: über dem Wert. Fragen Sie den Versorger oder das Gesundheitsamt und lassen Sie die Messung bestätigen.`,
        open: `${name}: Die Messung war nicht empfindlich genug für einen Vergleich.`,
      };
      result.className = 'cont-check-result is-' + state;
      result.textContent = texts[state] + (less ? '' : (en ? ` That is ${percent}% of it.` : ` Das sind ${percent} % davon.`)) + ' ' + label + '.';
    };
    [key, value, unit].forEach((el) => el && el.addEventListener('input', update));
  });
})();
