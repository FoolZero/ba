/* Physical pin positions, foul display and bowling score notation. Numeric rolls stay in sync with PHP. */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  root.BowlingPins = api;
})(typeof globalThis === 'object' ? globalThis : this, function () {
  const PIN_ROWS = [[7, 8, 9, 10], [4, 5, 6], [2, 3], [1]];
  const PINS = PIN_ROWS.flat();
  // Seven vertical tracks used for split recognition (not the four rack-depth rows).
  const SPLIT_ROWS = [[7], [4], [2, 8], [1, 5], [3, 9], [6], [10]];
  function readRolls(text) {
    if (!text || !text.trim()) return [];
    if (!/^\s*(?:\d{1,2}\s*,\s*){0,2}\d{1,2}\s*$/.test(text)) return null;
    const rolls = text.split(',').map(Number);
    return rolls.every(n => Number.isInteger(n) && n >= 0 && n <= 10) ? rolls : null;
  }
  function maxRolls(frame, rolls) {
    if (frame < 9) return rolls[0] === 10 ? 1 : 2;
    return rolls[0] === 10 || (rolls.length >= 2 && rolls[0] + rolls[1] === 10) ? 3 : 2;
  }
  function available(frame, layouts, roll) {
    if (roll === 0 || (frame === 9 && (
      (roll === 1 && layouts[0] && layouts[0].length === 10) ||
      (roll === 2 && ((layouts[0] && layouts[0].length !== 10 && layouts[0].length + (layouts[1] || []).length === 10) || (layouts[1] && layouts[1].length === 10)))
    ))) return [...PINS];
    const previous = roll === 2 && frame === 9 && layouts[0]?.length === 10 ? layouts[1] : layouts.slice(0, roll).flat();
    return PINS.filter(pin => !previous.includes(pin));
  }
  function inferLayouts(frame, rolls) {
    const layouts = [];
    for (let i = 0; i < rolls.length; i++) {
      const availablePins = available(frame, layouts, i);
      layouts.push(availablePins.slice(0, Math.max(0, Math.min(rolls[i], availablePins.length))));
    }
    return layouts;
  }
  function validLayouts(frame, rolls, layouts) {
    if (!Array.isArray(rolls) || !Array.isArray(layouts) || layouts.length !== rolls.length) return false;
    if (rolls.length > maxRolls(frame, rolls) || (frame < 9 && rolls[0] === 10 && rolls.length !== 1)) return false;
    const prior = [];
    for (let i = 0; i < layouts.length; i++) {
      const pins = layouts[i];
      if (!Array.isArray(pins) || pins.length !== rolls[i] || new Set(pins).size !== pins.length ||
          pins.some(p => !Number.isInteger(p) || p < 1 || p > 10)) return false;
      const rack = available(frame, prior, i);
      if (pins.some(p => !rack.includes(p))) return false;
      prior.push(pins);
    }
    return true;
  }
  // A split requires the headpin to have fallen and at least two occupied tracks,
  // separated by an entirely empty track. Adjacent tracks alone are not a split.
  function isSplit(firstRollPins) {
    if (!Array.isArray(firstRollPins) || !firstRollPins.includes(1)) return false;
    const down = new Set(firstRollPins);
    const occupied = SPLIT_ROWS.map(row => row.some(pin => !down.has(pin)));
    const indices = occupied.map((yes, i) => yes ? i : -1).filter(i => i >= 0);
    return indices.some((v, i) => i > 0 && v - indices[i - 1] > 1);
  }
  function notation(frame, rolls, fouls = [], layouts = null) {
    if (!Array.isArray(rolls)) return [];
    const split = rolls.length > 1 && validLayouts(frame, rolls, layouts) && isSplit(layouts[0]);
    return rolls.map((n, r) => {
      let text = n === 0 ? '-' : String(n);
      const spare = r === 1 && rolls[0] !== 10 && rolls[0] + n === 10 ||
        frame === 9 && r === 2 && rolls[0] === 10 && rolls[1] !== 10 && rolls[1] + n === 10;
      const freshRack = r === 0 || frame === 9 && (r === 1 && rolls[0] === 10 ||
        r === 2 && (rolls[0] !== 10 && rolls[0] + rolls[1] === 10 || rolls[1] === 10));
      if (fouls.includes(r)) text = 'F';
      else if (spare) text = '/';
      else if (freshRack && n === 10) text = 'X';
      return { text, circled: r === 1 && split };
    });
  }
  function updateRoll(frame, current, roll, action, pin, defaultAll = false) {
    const layouts = current.slice(0, roll + 1).map(pins => [...pins]);
    const wasMissing = layouts.length <= roll;
    while (layouts.length <= roll) layouts.push([]);
    const rack = available(frame, layouts.slice(0, roll), roll);
    if (action === 'pin') {
      if (!rack.includes(pin)) return null;
      const pins = wasMissing && defaultAll ? [...rack] : layouts[roll];
      const at = pins.indexOf(pin);
      if (at >= 0) pins.splice(at, 1); else pins.push(pin);
      layouts[roll] = pins.sort((a, b) => a - b);
    } else if (action === 'all' || action === 'confirm' && wasMissing) layouts[roll] = rack;
    else if (action === 'zero' || action === 'foul') layouts[roll] = [];
    else if (action !== 'confirm') return null;
    return layouts;
  }
  return {PIN_ROWS, PINS, SPLIT_ROWS, readRolls, maxRolls, available, inferLayouts, validLayouts, isSplit, notation, updateRoll};
});
