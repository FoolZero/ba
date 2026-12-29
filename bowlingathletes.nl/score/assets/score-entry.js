'use strict';
(() => {
  const container = document.querySelector('#games');
  const add = document.querySelector('#addGame');
  const form = document.querySelector('#scoreForm');
  const summary = document.querySelector('#liveStats');
  let games = Array.isArray(window.BA_INITIAL) && window.BA_INITIAL.length ? window.BA_INITIAL : [{mode:'final',pins:'',frames:null}];
  function escapeHTML(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
  function defaultFrames() { return Array.from({length:10}, (_,i) => i === 9 ? ['', '', ''] : ['', '']); }
  function normalize(g) { return {mode:g.mode === 'frames' ? 'frames':'final', pins:g.pins ?? '', frames:Array.isArray(g.frames)?g.frames:defaultFrames()}; }
  games = games.map(normalize);
  function render() {
    container.innerHTML = games.map((game, i) => {
      let frames = '';
      game.frames.forEach((frame, f) => {
        const values = [0,1,...(f === 9 ? [2] : [])];
        frames += `<div class="frame"><b>${f+1}</b><div class="rolls">${values.map(r => `<label><span class="sr-only">Frame ${f+1}, worp ${r+1}</span><input data-roll="${r}" data-frame="${f}" data-game="${i}" type="number" min="0" max="10" step="1" name="games[${i}][frames][${f}][${r}]" value="${escapeHTML(frame?.[r] ?? '')}" placeholder="–" inputmode="numeric"></label>`).join('')}</div></div>`;
      });
      return `<article class="game-block"><div class="game-head"><strong>GAME ${i+1}</strong><div><button class="small-button remove" type="button" data-remove="${i}" ${games.length===1?'disabled':''}>Verwijderen</button></div></div><div class="mode-pills"><label><input type="radio" name="games[${i}][mode]" value="final" ${game.mode==='final'?'checked':''} data-mode="${i}"> Eindscore</label><label><input type="radio" name="games[${i}][mode]" value="frames" ${game.mode==='frames'?'checked':''} data-mode="${i}"> Per frame</label></div><div class="final-entry" ${game.mode==='frames'?'hidden':''}><label class="field">Eindscore (0–300)<input type="number" min="0" max="300" step="1" name="games[${i}][pins]" data-pin="${i}" value="${escapeHTML(game.pins)}" placeholder="Bijv. 178" ${game.mode==='final'?'required':''}></label></div><div class="frames-entry" ${game.mode==='final'?'hidden':''}><div class="frame-grid">${frames}</div><p class="muted">Strike: vul 10 in bij de eerste worp. Spare: twee worpen samen 10. Frame 10 toont bonusworp(en) waar nodig.</p></div><div class="game-result" id="result-${i}" aria-live="polite"></div></article>`;
    }).join('');
    games.forEach((g,i) => { if (g.mode === 'frames') setRollStates(i); });
    updateSummary();
  }
  function setRollStates(i) {
    const game = games[i];
    for(let f=0;f<10;f++) {
      const frame = game.frames[f] || [];
      const a = Number(frame[0]), b = Number(frame[1]);
      const firstValid = frame[0] !== '' && frame[0] != null && Number.isInteger(a) && a>=0 && a<=10;
      const strike = firstValid && a === 10;
      const inputs = [...container.querySelectorAll(`[data-game="${i}"][data-frame="${f}"]`)];
      const second = inputs.find(x=>x.dataset.roll==='1');
      if (f < 9) {
        if (second) { second.disabled = strike; if (strike) { game.frames[f] = [frame[0]]; second.value = ''; } }
      } else {
        const third = inputs.find(x=>x.dataset.roll==='2');
        const bonus = firstValid && frame[1] !== '' && frame[1] != null && (strike || a+b===10);
        if (third) {
          third.disabled = !bonus;
          if (!bonus) { game.frames[f] = [frame[0], frame[1]]; third.value = ''; }
        }
      }
    }
  }
  function scoreFrames(frames) {
    if (frames.length!==10) throw Error('Er zijn tien frames nodig.');
    const rolls = [], offsets=[];
    for(let f=0;f<10;f++) {
      const raw = frames[f] || [];
      const v = raw.map(x=>x==='' || x==null ? NaN : Number(x));
      if(v.some(x=>!Number.isInteger(x)||x<0||x>10)) throw Error(`Vul alle worpen van frame ${f+1} in.`);
      if(f<9) {
        if(!(v.length===1&&v[0]===10) && !(v.length===2&&v[0]<10&&v[0]+v[1]<=10)) throw Error(`Frame ${f+1} is niet geldig.`);
      } else {
        const bonus=v[0]===10 || v[0]+v[1]===10;
        if(v.length!==(bonus?3:2)|| (v[0]!==10&&v[0]+v[1]>10) || (v[0]===10&&v[1]!==10&&v[1]+v[2]>10)) throw Error('Frame 10 is niet geldig.');
      }
      offsets.push(rolls.length); rolls.push(...v);
    }
    let score=0;
    for(let f=0;f<9;f++) {
      const a=offsets[f];
      if(rolls[a]===10) score+=10+rolls[a+1]+rolls[a+2];
      else if(rolls[a]+rolls[a+1]===10) score+=10+rolls[a+2];
      else score+=rolls[a]+rolls[a+1];
    }
    return score+frames[9].map(Number).reduce((a,b)=>a+b,0);
  }
  function currentScore(g) {
    if(g.mode==='frames') return scoreFrames(g.frames);
    const s=String(g.pins);
    if(!/^(?:300|[12]?[0-9]{1,2})$/.test(s)||Number(s)>300) throw Error('Eindscore moet 0–300 zijn.');
    return Number(s);
  }
  function updateSummary() {
    let total=0, valid=0;
    games.forEach((g,i)=>{
      const result = document.getElementById(`result-${i}`);
      try { const score=currentScore(g); total+=score; valid++; if(result) result.textContent=`Berekende score: ${score}`; }
      catch(e) { if(result) result.textContent=`Nog niet compleet: ${e.message}`; }
    });
    summary.textContent=`${valid} van ${games.length} games · ${total} pins · gemiddelde ${valid?(total/valid).toFixed(2).replace('.',','):'—'}`;
  }
  container.addEventListener('input', e=>{
    const t=e.target;
    if(t.dataset.pin!==undefined) games[+t.dataset.pin].pins=t.value;
    if(t.dataset.roll!==undefined) {
      const i=+t.dataset.game, f=+t.dataset.frame, r=+t.dataset.roll;
      games[i].frames[f] ||= [];
      games[i].frames[f][r]=t.value;
      setRollStates(i);
    }
    updateSummary();
  });
  container.addEventListener('change',e=>{
    if(e.target.dataset.mode!==undefined) { const i=+e.target.dataset.mode; games[i].mode=e.target.value; render(); }
  });
  container.addEventListener('click',e=>{
    const t=e.target.closest('[data-remove]');
    if(t && games.length>1) { games.splice(+t.dataset.remove,1); render(); }
  });
  add.addEventListener('click',()=> {if(games.length>=100){alert('Maximaal 100 games per serie.');return;} games.push(normalize({mode:'final',pins:'',frames:null}));render();});
  form.addEventListener('submit',e=>{
    if(!games.length || games.length>100) { e.preventDefault(); alert('Voer 1 tot 100 games in.');return; }
    try {games.forEach((g,i)=>{try{currentScore(g);}catch(err){throw Error(`Game ${i+1}: ${err.message}`);}});}
    catch(err){e.preventDefault();alert(err.message);}
    // Disabled/hidden frame fields are omitted for final score mode; likewise the final-score field on frame mode.
    games.forEach((g,i)=>{
      const pins=form.querySelector(`[data-pin="${i}"]`);
      if(pins) pins.disabled=g.mode==='frames';
      form.querySelectorAll(`[data-game="${i}"][data-frame]`).forEach(el=>{if(g.mode==='final') el.disabled=true;});
    });
  });
  render();
})();
