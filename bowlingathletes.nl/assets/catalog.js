for(const input of document.querySelectorAll('.catalog-search')){
  const rows=[...document.querySelectorAll('#'+input.dataset.target+' tbody tr')];
  input.addEventListener('input',()=>{const v=input.value.trim().toLocaleLowerCase('nl');for(const row of rows)row.hidden=!row.textContent.toLocaleLowerCase('nl').includes(v);});
}
