<?php
/** Public score-tracker handbook. Included from the help_scores route. */
if (!isset($page) || $page !== 'help_scores') { http_response_code(403); exit; }
?>
<article class="panel reading score-help">
  <p>Deze handleiding hoort bij de scoretracker van Bowling Athletes 2.0. Open het onderdeel <a href="<?= h(url('score')) ?>">Scores</a> om openbare resultaten te bekijken. Je hebt een MyBB-account nodig om eigen speeldagen en games op te slaan.</p>
  <h2>1. Speeldag invoeren</h2>
  <ol>
    <li>Log in via MyBB, ga naar <strong>Scores</strong> en kies <strong>Scores invoeren</strong>.</li>
    <li>Kies speeldatum, type, activiteit en of de resultaten gedeeld mogen worden.</li>
    <li>Vul indien gewenst bowlingcentrum, oliepatroon, seizoen en competitie in. Een baannummer is optioneel per game.</li>
    <li>Voeg maximaal twaalf games toe; je kunt per game kiezen tussen <strong>Eindscore</strong> en <strong>Per frame</strong>.</li>
    <li>Klik <strong>Speeldag opslaan</strong>. Daarna kun je de speeldag via <strong>Speeldagen</strong> weer bewerken.</li>
  </ol>
  <h2>2. Pins per worp bijwerken</h2>
  <p>Kies <strong>Per frame</strong>. Selecteer frame 1–10, vervolgens de betreffende worp. Bij een nieuwe worp worden alle beschikbare pins standaard als omgevallen getoond. Klik op de afzonderlijke pins die zijn blijven staan: de stand wisselt per klik. Bevestig met <strong>Worp bevestigen</strong> en ga naar de volgende worp.</p>
  <p><strong>Alles om ↔ Niks om</strong> wisselt tussen alle beschikbare pins en geen pins. <strong>Spare · resterende pins</strong> is beschikbaar bij de tweede worp, als er na de eerste worp nog pins staan. Met <strong>0 pins</strong> registreer je een misser, met <strong>F · foulline</strong> een foutworp. De handmatige framevelden zijn bedoeld als alternatief voor grafische pinselectie.</p>
  <h2>3. Scoreberekening</h2>
  <p>Een gewone frame telt de omgevallen pins van beide worpen. Bij een <strong>strike (X)</strong> vallen alle tien pins in de eerste worp; je krijgt tien plus de volgende twee worpen. Een <strong>spare (/)</strong> is tien pins over twee worpen; je krijgt tien plus de volgende worp. Een misser staat als <strong>–</strong>, een foul als <strong>F</strong>. Bij een strike of spare in frame 10 mag je bonusworpen invoeren. De maximale game-score is 300.</p>
  <h2>4. Je gegevens en statistieken</h2>
  <p>Via <strong>Dashboard</strong> bekijk je persoonlijke totalen en gemiddelden. Je profiel en elke speeldag hebben apart een openbaarheidsinstelling. Alleen resultaten van openbare profielen én gedeelde speeldagen verschijnen in ranglijsten. Beheer je eigen speeldagen via <strong>Speeldagen</strong>; beheerders kunnen onjuiste registraties corrigeren.</p>
  <p>De <strong>Catalogus</strong>-menuknop is zichtbaar voor MyBB-moderators en beheerders. De openbare cataloguspagina is ook via een rechtstreekse link bereikbaar; ingelogde gebruikers kunnen daar een centrum of patroon voorstellen. Bestaande catalogusitems wijzigen of verwijderen kan alleen via <strong>Beheer → Catalogus beheren</strong> door een BA-beheerder.</p>
</article>
