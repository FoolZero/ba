(() => {
  const container=document.querySelector('#games'), btn=document.querySelector('#add-game');
  if(!container || !btn) return;
  let serial=0;
  for(const card of container.querySelectorAll('.game-card')) serial=Math.max(serial,Number(card.dataset.index)+1);
  function newCard(i) {
    const card=document.createElement('div');card.className='game-card';card.dataset.index=i;
    card.innerHTML=`<div class="game-heading"><strong>Game</strong> <button class="subtle remove-game" type="button">Verwijder game</button></div><label>Invoermethode <select name="games[${i}][mode]" class="mode"><option value="total">Eindscore</option><option value="frames">Per frame</option></select></label><label>Baannummer (optioneel)<input type="number" min="1" max="999" name="games[${i}][lane_number]"></label><div class="total-box"><label>Score (0-300)<input type="number" min="0" max="300" name="games[${i}][score]" value="" required></label></div><div class="frames-box"><div class="frames-grid">${Array.from({length:10},(_,j)=>`<label>Frame ${j+1}<input name="games[${i}][frames][${j}]" placeholder="${j===9?'10,10,10':'7,3'}"></label>`).join('')}</div><p class="computed"></p></div>`;
    return card;
  }
  function sync(card) {
    const mode=card.querySelector('.mode').value, isFrames=mode==='frames';
    card.querySelector('.total-box').hidden=isFrames;card.querySelector('.frames-box').hidden=!isFrames;
    card.querySelector('.total-box input').required=!isFrames;
    for(const input of card.querySelectorAll('.frames-box input')) input.required=isFrames;
    const output=card.querySelector('.computed');
    if(isFrames){try{output.textContent='Berekende score: '+BowlingScore.score([...card.querySelectorAll('.frames-box input')].map(x=>x.value));output.className='computed success';}catch(e){output.textContent='Nog niet compleet of ongeldig: '+e.message;output.className='computed';}}
  }
  function refresh(){for(const [i,card] of [...container.querySelectorAll('.game-card')].entries()){card.querySelector('.game-heading strong').textContent='Game '+(i+1);sync(card);}btn.disabled=container.children.length>=12;}
  btn.addEventListener('click',()=>{if(container.children.length>=12)return;container.append(newCard(serial++));refresh();});
  container.addEventListener('click',e=>{if(e.target.closest('.remove-game') && container.children.length>1){e.target.closest('.game-card').remove();refresh();}});
  container.addEventListener('input',e=>{const c=e.target.closest('.game-card');if(c)sync(c);});
  container.addEventListener('change',e=>{const c=e.target.closest('.game-card');if(c)sync(c);});
  if(!container.children.length) container.append(newCard(serial++));
  refresh();
})();
// Use the canonical weight category for legacy type changes, while allowing manual choice later.
(() => {
  const kind=document.querySelector('select[name="kind"]');
  const activity=document.querySelector('select[name="activity_id"]');
  if(!kind||!activity)return;
  kind.addEventListener('change',()=>{
    const desired=kind.value==='training'?'Training':'Huisleague';
    for(const option of activity.options)if(option.textContent.trim()===desired){activity.value=option.value;break;}
  });
})();
