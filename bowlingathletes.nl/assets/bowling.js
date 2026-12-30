/* Scoring engine, kept in sync with server-side app/bowling.php. */
(function(root) {
  function score(fields) {
    if (!Array.isArray(fields) || fields.length !== 10) throw Error('Er zijn 10 frames nodig.');
    const frames = fields.map((text, i) => {
      if (typeof text !== 'string' || !/^\s*(?:\d{1,2}\s*,\s*){0,2}\d{1,2}\s*$/.test(text)) throw Error('Controleer frame ' + (i+1));
      const a = text.split(',').map(Number);
      if (a.some(v => v < 0 || v > 10)) throw Error('Een worp mag maximaal 10 zijn.');
      if (i < 9) {
        if (a[0] === 10 && a.length !== 1) throw Error('Strike: slechts één worp.');
        if (a[0] !== 10 && (a.length !== 2 || a[0] + a[1] > 10)) throw Error('Twee worpen nodig.');
      } else {
        if (a.length < 2 || (a[0] === 10 && (a.length !== 3 || (a[1]<10 && a[1]+a[2]>10))) || (a[0] !== 10 && ((a[0]+a[1]===10 && a.length!==3) || (a[0]+a[1]!==10 && (a[0]+a[1]>10 || a.length!==2))))) throw Error('Ongeldig tiende frame.');
      }
      return a;
    });
    const rolls = frames.flat(); let total = 0, j=0;
    for(let i=0;i<10;i++) {
      if(i===9) {total+=frames[9].reduce((a,b)=>a+b,0); break;}
      if(rolls[j]===10) {total+=10+rolls[j+1]+rolls[j+2];j++;}
      else {const a=rolls[j],b=rolls[j+1];total+=a+b===10?10+rolls[j+2]:a+b;j+=2;}
    }
    if(total>300) throw Error('Onmogelijke totaalscore.');
    return total;
  }
  root.BowlingScore = {score};
})(typeof module==='object' ? module.exports : window);
