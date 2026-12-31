(() => {
  const container = document.querySelector('#games'), addButton = document.querySelector('#add-game');
  if (!container || !addButton) return;
  const P = BowlingPins;
  let serial = 0;
  for (const card of container.querySelectorAll('.game-card')) serial = Math.max(serial, Number(card.dataset.index) + 1);
  const frameFields = i => Array.from({length:10}, (_,f) => `<label>Frame ${f+1}<input name="games[${i}][frames][${f}]" value="" placeholder="${f===9?'10,10,10':'7,3'}"></label>`).join('');
  function newCard(i) {
    const card = document.createElement('div'); card.className = 'game-card'; card.dataset.index = i;
    card.innerHTML = `<div class="game-heading"><strong>Game</strong><button type="button" class="subtle remove-game">Verwijder game</button></div>
      <label>Invoermethode <select name="games[${i}][mode]" class="mode"><option value="total">Eindscore</option><option value="frames">Per frame</option></select></label>
      <div class="total-box"><label>Score (0-300)<input type="number" min="0" max="300" name="games[${i}][score]" value="" required></label></div>
      <div class="frames-box"><input type="hidden" class="pin-data" name="games[${i}][pins]" value=""><div class="pin-editor"></div>
        <details class="manual-frames"><summary>Framecijfers handmatig invoeren</summary><div class="frames-grid">${frameFields(i)}</div></details>
        <p class="computed" aria-live="polite"></p></div>
      <label>Baannummer (optioneel)<input type="number" min="1" max="999" name="games[${i}][lane_number]"></label>`;
    return card;
  }
  function fields(card) { return [...card.querySelectorAll('.frames-grid input')]; }
  function state(card) {
    if (card._pinState) return card._pinState;
    let stored = null;
    try { stored = JSON.parse(card.querySelector('.pin-data').value); } catch (_) { /* legacy scores */ }
    let layouts = Array.isArray(stored) ? stored : stored && stored.layouts;
    if (!Array.isArray(layouts) || layouts.length !== 10) layouts = Array(10).fill(null);
    let fouls = !Array.isArray(stored) && stored && stored.fouls;
    if (!Array.isArray(fouls) || fouls.length !== 10) fouls = Array(10).fill(null);
    card._pinState = {frame:0, roll:0, layouts, fouls};
    return card._pinState;
  }
  function frameRolls(card, f) { return P.readRolls(fields(card)[f].value); }
  function layoutsFor(card, f) {
    const rolls = frameRolls(card, f) || [];
    const saved = state(card).layouts[f];
    return P.validLayouts(f, rolls, saved) ? saved.map(pins => [...pins]) : P.inferLayouts(f, rolls);
  }
  function store(card) {
    const s = state(card);
    card.querySelector('.pin-data').value = JSON.stringify({layouts:s.layouts, fouls:s.fouls});
  }
  function setFrame(card, f, r, layouts, isFoul = false, preserveFoul = false) {
    fields(card)[f].value = layouts.map(pins => pins.length).join(',');
    const s = state(card);
    s.layouts[f] = layouts.map(pins => [...pins]);
    const oldFouls = Array.isArray(s.fouls[f]) ? s.fouls[f] : [];
    s.fouls[f] = oldFouls.filter(i => i < r || preserveFoul && i === r);
    if (isFoul) s.fouls[f].push(r);
    store(card);
  }
  function selectNext(card) {
    const s = state(card), rolls = frameRolls(card, s.frame) || [];
    const count = P.maxRolls(s.frame, rolls);
    if (rolls.length <= s.roll) return;
    if (s.roll + 1 < count) s.roll++;
    else if (s.frame < 9) { s.frame++; s.roll = 0; }
    else s.roll = Math.max(0, count-1);
  }
  function selectPrevious(card) {
    const s = state(card);
    if (s.roll > 0) s.roll--;
    else if (s.frame > 0) { s.frame--; s.roll = Math.max(0, (frameRolls(card, s.frame) || []).length - 1); }
  }
  function perform(card, action, pin) {
    const s = state(card), f = s.frame, r = s.roll;
    const rolls = frameRolls(card, f) || [];
    if (r >= P.maxRolls(f, rolls) || (r > 0 && rolls.length < r)) return;
    const previous = layoutsFor(card, f);
    const rack = P.available(f, previous.slice(0, r), r);
    const toggling = action === 'toggle';
    const confirming = action === 'confirm';
    if (toggling) {
      const current = rolls.length <= r ? rack : previous[r];
      action = current.length === rack.length ? 'zero' : 'all';
    }
    const layouts = P.updateRoll(f, previous, r, action, pin, rolls.length <= r);
    if (!layouts) return;
    setFrame(card, f, r, layouts, action === 'foul', confirming);
    // Pins can be unchecked before confirmation. Navigating is explicit, never triggered by a pin click.
    if (action !== 'pin' && !toggling) selectNext(card);
    render(card);
  }
  function tokens(parent, items) {
    const label = document.createElement('span'); label.className = 'frame-notation';
    for (const item of items) {
      const digit = document.createElement('span');
      digit.className = `frame-symbol${item.circled ? ' split-symbol' : ''}`;
      digit.textContent = item.text;
      if (item.circled) digit.title = 'Split na de eerste worp';
      label.append(digit);
    }
    parent.append(label);
  }
  function render(card) {
    const s = state(card), editor = card.querySelector('.pin-editor');
    const frames = fields(card);
    const nav = document.createElement('div'); nav.className = 'pin-frames'; nav.setAttribute('aria-label', 'Selecteer een frame');
    for (let f = 0; f < 10; f++) {
      const button = document.createElement('button'); button.type = 'button'; button.className = `pin-frame ${f===s.frame?'active':''}`;
      button.dataset.frame = f; button.setAttribute('aria-pressed', f === s.frame ? 'true' : 'false');
      const number = document.createElement('span'); number.textContent = String(f+1); button.append(number);
      const rollsF = frameRolls(card, f) || [];
      const saved = s.layouts[f];
      tokens(button, P.notation(f, rollsF, s.fouls[f] || [], P.validLayouts(f, rollsF, saved) ? saved : null));
      nav.append(button);
    }
    const rolls = frameRolls(card, s.frame) || [];
    const maximum = P.maxRolls(s.frame, rolls);
    s.roll = Math.min(s.roll, Math.max(0, maximum - 1));
    const layouts = layoutsFor(card, s.frame);
    const canEdit = s.roll === 0 || rolls.length >= s.roll;
    const rack = canEdit ? P.available(s.frame, layouts.slice(0,s.roll), s.roll) : [];
    const isNew = rolls.length <= s.roll;
    const down = canEdit ? (isNew ? rack : layouts[s.roll] || []) : [];
    const panel = document.createElement('section'); panel.className = 'pin-panel';
    const title = document.createElement('h3'); title.textContent = `Frame ${s.frame+1} · worp ${s.roll+1}`; panel.append(title);
    const tabs = document.createElement('div'); tabs.className = 'pin-rolls';
    for (let r = 0; r < maximum; r++) {
      const tab = document.createElement('button'); tab.type='button'; tab.className=`subtle pin-roll ${r===s.roll?'selected':''}`;
      tab.dataset.roll = r; tab.disabled = r > 0 && rolls.length < r;
      tab.setAttribute('aria-pressed', r === s.roll ? 'true' : 'false');
      const score = P.notation(s.frame, rolls, s.fouls[s.frame] || [], s.layouts[s.frame] || null);
      tab.textContent = `Worp ${r+1}${score[r] === undefined?'':` (${score[r].text})`}`; tabs.append(tab);
    }
    panel.append(tabs);
    const rackEl = document.createElement('div'); rackEl.className = 'pin-rack'; rackEl.setAttribute('role','group'); rackEl.setAttribute('aria-label','Klik de pins aan die blijven staan');
    for (const row of P.PIN_ROWS) {
      const line = document.createElement('div'); line.className = 'pin-row';
      for (const p of row) {
        const fallen = down.includes(p), available = rack.includes(p);
        const button = document.createElement('button'); button.type='button'; button.className=`pin ${!available?'absent':fallen?'fallen':'standing'}`;
        button.dataset.pin=p; button.disabled=!available || !canEdit; button.setAttribute('aria-pressed',fallen?'true':'false');
        button.setAttribute('aria-label',`Pin ${p}: ${!available?'niet beschikbaar':fallen?'omgevallen; klik als deze is blijven staan':'staat nog; klik om als omgevallen te markeren'}`);
        button.textContent=p; line.append(button);
      }
      rackEl.append(line);
    }
    panel.append(rackEl);
    const status = document.createElement('p'); status.className='pin-status';
    status.textContent = `${isNew?'Standaard (nog niet bevestigd): ':'Omgevallen in deze worp: '}${down.length}. ${rack.length-down.length} pins staan nog.`; panel.append(status);
    if (rolls.length && s.layouts[s.frame]===null) {
      const hint=document.createElement('p'); hint.className='pin-hint';
      hint.textContent='Bij eerder ingevoerde cijfers zijn exacte pinposities onbekend; de getoonde opstelling is indicatief.'; panel.append(hint);
    }
    const tools = document.createElement('div'); tools.className='pin-actions';
    const makeAction=(text,act,disabled=false)=>{ const b=document.createElement('button');b.type='button';b.className='subtle';b.dataset.pinAction=act;b.textContent=text;b.disabled=disabled;tools.append(b);};
    makeAction('Worp bevestigen', 'confirm', !canEdit);
    makeAction('Alles om ↔ Niks om', 'toggle', !canEdit);
    // Zero in the first roll still allows a spare; only a fresh tenth-frame strike starts another rack.
    if (s.roll===1 && rolls[0] !== undefined && rolls[0] !== 10) makeAction('Spare · resterende pins', 'all', !canEdit);
    makeAction('0 pins', 'zero', !canEdit);
    makeAction('F · foulline', 'foul', !canEdit);
    makeAction('Vorige worp / frame', 'previous',s.frame===0&&s.roll===0);
    makeAction('Volgende worp / frame', 'next', !canEdit || rolls.length <= s.roll || (s.frame===9 && s.roll === maximum-1));
    panel.append(tools);
    const legend=document.createElement('p');legend.className='pin-legend';legend.textContent='Groen = omgevallen · Licht = blijft staan · Grijs = al weg. Een nieuwe worp begint met alles om: klik alleen de pins aan die blijven staan en bevestig de worp. F telt als nul pins.'; panel.append(legend);
    editor.replaceChildren(nav,panel);
  }
  function sync(card) {
    const isFrames = card.querySelector('.mode').value === 'frames';
    card.querySelector('.total-box').hidden = isFrames;
    card.querySelector('.frames-box').hidden = !isFrames;
    card.querySelector('.total-box input').required = !isFrames;
    for (const input of fields(card)) input.required = isFrames;
    if (!isFrames) return;
    const output = card.querySelector('.computed');
    try {
      output.textContent = 'Berekende score: ' + BowlingScore.score(fields(card).map(x=>x.value));
      output.className='computed success';
    } catch (e) {
      output.textContent='Nog niet compleet of ongeldig: '+e.message;
      output.className='computed';
    }
    render(card);
  }
  function refresh() {
    for (const [i, card] of [...container.querySelectorAll('.game-card')].entries()) {
      card.querySelector('.game-heading strong').textContent = 'Game '+(i+1); sync(card);
    }
    addButton.disabled = container.children.length >= 12;
  }
  addButton.addEventListener('click',() => {if(container.children.length >= 12)return;container.append(newCard(serial++));refresh();});
  container.addEventListener('click', e => {
    const card=e.target.closest('.game-card'); if(!card)return;
    if (e.target.closest('.remove-game')) {if(container.children.length>1){card.remove();refresh();}return;}
    const frame=e.target.closest('[data-frame]');
    if (frame) {const s=state(card);s.frame=Number(frame.dataset.frame);s.roll=0;render(card);return;}
    const roll=e.target.closest('[data-roll]');
    if (roll) {state(card).roll=Number(roll.dataset.roll);render(card);return;}
    const pin=e.target.closest('[data-pin]');
    if (pin) {perform(card,'pin',Number(pin.dataset.pin));sync(card);return;}
    const action=e.target.closest('[data-pin-action]');
    if (!action)return;
    const which=action.dataset.pinAction;
    if (which==='next') selectNext(card);
    else if (which==='previous') selectPrevious(card);
    else perform(card,which);
    sync(card);
  });
  container.addEventListener('input',e=>{
    const card=e.target.closest('.game-card');if(!card)return;
    if(e.target.closest('.frames-grid')) {
      const f=fields(card).indexOf(e.target);
      state(card).layouts[f]=null;
      state(card).fouls[f]=null;
      store(card);
    }
    sync(card);
  });
  container.addEventListener('change',e=>{const card=e.target.closest('.game-card');if(card)sync(card);});
  if(!container.children.length)container.append(newCard(serial++));
  refresh();
})();
// Choose the default activity when the type changes.
(() => {
  const kind=document.querySelector('select[name="kind"]');
  const activity=document.querySelector('select[name="activity_id"]');
  if(!kind||!activity)return;
  kind.addEventListener('change',()=>{
    const desired=kind.value==='training'?'Training':'Huisleague';
    for(const option of activity.options)if(option.textContent.trim()===desired){activity.value=option.value;break;}
  });
})();
