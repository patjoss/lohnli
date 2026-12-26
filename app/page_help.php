<?php
/** Online-Anleitung für Admins (mit Bildschirmfotos aus Beispieldaten) */
page_head('Anleitung', 'help');
$img = fn(string $f, string $alt) => '<figure class="hf"><a href="assets/guide/' . $f . '" target="_blank"><img src="assets/guide/' . $f . '" alt="' . h($alt) . '" loading="lazy"></a><figcaption>' . h($alt) . '</figcaption></figure>';
$toc = ['start' => 'Überblick und Anmeldung', 'setup' => 'Einstellungen einrichten', 'people' => 'Mitarbeitende', 'month' => 'Monatsabrechnung',
        'list' => 'Abrechnungen und Vergleich', 'remind' => 'Erinnerungen', 'emp' => 'Erfassungsseite für Mitarbeitende', 'regeln' => 'Regeln: Absenzen und Richtwerte', 'verfahren' => 'Abrechnungsverfahren', 'spesen' => 'Spesen genehmigen', 'year' => 'Jahresabschluss', 'pdf' => 'PDFs ansehen, drucken, mailen', 'more' => 'Dokumente, Backup, Sicherheit, Austritt', 'faq' => 'Probleme und Lösungen'];
?>
<div class="page-head"><div class="grow"><h1>Anleitung</h1><p class="sub">So funktioniert die Lohn-App – Schritt für Schritt. Die Bilder zeigen Beispieldaten.</p></div>
  <button class="btn noprint" data-print><?= icon('print') ?> Drucken</button></div>

<div class="help">
<nav class="help-toc card noprint"><b>Inhalt</b><?php foreach ($toc as $k => $t): ?><a href="#<?= $k ?>"><?= h($t) ?></a><?php endforeach; ?></nav>
<div class="help-body">

<section class="card" id="start">
<h2>Überblick und Anmeldung</h2>
<p>Lohnli macht die Lohnabrechnung für Hausangestellte einfach: Die Mitarbeitenden erfassen ihre Stunden selbst per QR-Code, ihr erstellt am Monatsende mit wenigen Klicks Lohnabrechnung und Zahlungsdatei fürs E-Banking, und im Januar liefert die App alle Werte für SVA, UVG und Lohnausweis.</p>
<p>Die Übersicht zeigt die wichtigsten Kennzahlen des Jahres mit Vergleich zum Vorjahr (Bruttolöhne, Kosten Arbeitgeber inkl. Lohnnebenkosten, Ausbezahlt, Stunden, Ø Kosten pro Stunde, Hochrechnung), ein Monatsdiagramm und die nächsten Termine. Die Begrüssung richtet sich nach der Tageszeit. Ein Monat läuft in vier Schritten ab – die Monatsseite zeigt sie als Leiste oben an:</p>
<ol><li><b>Stunden erfassen</b> – die Mitarbeiterin trägt ihre Einsätze ein (oder ihr selbst).</li>
<li><b>Abrechnung erstellen</b> – am Monatsende; die Lohnabrechnung geht per Mail an sie.</li>
<li><b>Zahlungsdatei an die Bank</b> – die XML-Datei (pain.001) kommt per Mail an die Person, die abrechnet (oder herunterladen) und wird im E-Banking hochgeladen.</li>
<li><b>Bezahlt</b> – nach der Zahlung abhaken.</li></ol>
<?= $img('01-uebersicht.jpg', 'Übersicht mit Kennzahlen, offenen Aufgaben und letzten Ereignissen') ?>
<h3>Anmelden</h3>
<ul><li><b>Anmeldung mit Authentik</b>: für alle Mitglieder der berechtigten Gruppe; beim ersten Login wird das Konto automatisch angelegt.</li>
<li><b>Mit Passkey anmelden</b>: Fingerabdruck oder Gesichtserkennung, einrichten unter <b>Mein Konto</b> (unten links auf deinen Namen klicken).</li>
<li><b>Passwort</b>: nur, wenn unter Einstellungen → Anmeldung erlaubt.</li></ul>
<p>Nach 4 Stunden ohne Aktivität (spätestens nach 7 Tagen) meldet die App ab. Abmelden: Symbol unten links neben deinem Namen.</p>
<?= $img('00-login.jpg', 'Anmeldeseite auf dem Handy') ?>
</section>

<section class="card" id="setup">
<h2>Einstellungen einrichten</h2>
<p>Alle Einstellungen findest du links unter <b>Einstellungen</b>, aufgeteilt in Register. Dein eigenes Konto (Name, E-Mail, Passwort, Passkeys, Verknüpfung mit Authentik) öffnest du mit einem Klick auf deinen <b>Namen unten links</b> → «Mein Konto».</p>
<div class="table-wrap"><table class="small">
<tr><th>Register</th><th>Was du einstellst</th></tr>
<tr><td>Admins</td><td>Weitere Admins einladen oder entfernen (mit Authentik-Gruppe meist nicht nötig)</td></tr>
<tr><td>Arbeitgeber</td><td>Name, Anschrift, Kanton und Telefon in <b>Zeiträumen</b>, IBAN des Lohnkontos, SVA-Abrechnungs-Nr., UVG-Versicherer, <b>Logo des Arbeitgebers</b> (erscheint auf allen PDFs)</td></tr>
<tr><td>Sozialversicherungen</td><td>AHV/ALV-Sätze und Arbeitgeberbeiträge in <b>Zeiträumen</b> (neuer Zeitraum ab 1. Januar), Rundung</td></tr>
<tr><td>Zahlung</td><td>Zahltag und Zahlungstext für die Zahlungsdatei</td></tr>
<tr><td>Mail</td><td>SMTP, Absender, Signatur, Versand (Abrechnung an die Person, Bericht an alle Admins, Zahlungsdatei an die abrechnende Person), Mail-Vorschau aller Mails, Testmail</td></tr>
<tr><td>Anmeldung</td><td>Authentik (Issuer, Client-ID, Secret, <b>Erforderliche Gruppe</b>), Passkey- und Passwort-Login, Zwei-Faktor-Pflicht</td></tr>
<tr><td>Erinnerungen</td><td>Mails vor Monatsende, für offene Abrechnungen und den Jahresabschluss; <b>eigene Erinnerungen</b> mit Tag und Uhrzeit</td></tr>
<tr><td>Backup</td><td>Automatisches Backup per Mail oder WebDAV (z. B. Nextcloud), Backup-Passwort, Backup jetzt senden oder herunterladen, Backup einspielen</td></tr>
<tr><td>System</td><td>Name und Logo der Anwendung, Cronjob-Befehl und letzter Lauf</td></tr>
</table></div>
<h3>Authentik anbinden</h3>
<ol><li>In Authentik einen <b>OAuth2/OpenID Provider</b> anlegen (Confidential, Scopes openid, email, profile), Redirect-URI: <code><?= h(base_url()) ?>/index.php?a=oidc_cb</code></li>
<li>Eine Application «Lohn» anlegen und unter <i>Policy / Group / User Bindings</i> die Gruppe der Berechtigten binden.</li>
<li>In der App unter Einstellungen → Anmeldung Issuer-URL, Client-ID, Client-Secret und bei <b>Erforderliche Gruppe</b> denselben Gruppennamen eintragen.</li>
<li>«Verbindung testen», abmelden und mit Authentik anmelden.</li>
<li>Wenn alles läuft: Passwort-Login und bei Bedarf den Passkey-Knopf ausschalten.</li></ol>
<?= $img('02-anmeldung.jpg', 'Einstellungen → Anmeldung') ?>
<h3>Cronjob für Erinnerungen und Backup</h3>
<p>In Plesk unter <i>Websites &amp; Domains → Geplante Aufgaben</i> eine Aufgabe anlegen, die <b>stündlich</b> läuft (Minute 0). Den Befehl zeigt Einstellungen → System. Stündlich braucht es, damit eigene Erinnerungen zur gewählten Uhrzeit kommen – alles andere (Backup, Monats- und Jahreserinnerungen) wird trotzdem nur einmal verschickt. Ohne Cronjob gibt es keine automatischen Erinnerungen und kein automatisches Backup.</p>
</section>

<section class="card" id="people">
<h2>Mitarbeitende</h2>
<p>Die Übersicht <b>Mitarbeitende</b> hat ein <b>Suchfeld</b> (Name, Ort, Tätigkeit, AHV-Nr., E-Mail) und den Schalter <b>Inaktive anzeigen</b> – ausgetretene Personen sind sonst ausgeblendet. Jede Person hat eine eigene Seite. Oben stehen die wichtigsten Kennzahlen (Stunden und Bruttolohn im Jahr, letzte Abrechnung, Ferien- und Krankheitstage), darunter die Register <b>Stammdaten</b>, <b>Lohn &amp; Zeiten</b> (inkl. «Lohn über die Zeit»), <b>Arbeitsvertrag</b>, <b>Dokumente</b>, <b>QR-Code</b> (mit Farbe der Person), <b>Änderungen</b> und <b>Status</b>. Stammdaten und Lohn &amp; Zeiten speicherst du jeweils im gewählten Zeitraum.</p>
<h3>Person erfassen</h3>
<ol><li>Mitarbeitende → <b>Neue Person</b>.</li>
<li>Person: Name, Adresse, E-Mail, <b>Sprache</b> (Mails, Seite und Dokumente in Deutsch, Englisch, Französisch, Italienisch, Spanisch oder Portugiesisch), Geburtsdatum, <b>Heimatstaat</b> und Verwandtschaftsgrad (für AHVeasy), AHV-Nr., IBAN.</li>
<li>Anstellung: Tätigkeit, Eintritt (später Austritt).</li>
<li>Lohn &amp; Abzüge: Stundenlohn ohne Ferien, Ferienzuschlag (10.64 % = 5 Wochen), optional Feiertagszuschlag, Steuerabzug, NBU.</li>
<li>Spesen und Arbeitszeiten (übliche Tage, Beginn, Stunden pro Einsatz – daraus entsteht «Heute wie immer»).</li>
<li><b>Speichern</b>. Liegt der Stundenlohn unter dem Mindestlohn, erscheint eine Warnung.</li></ol>
<?= $img('03-person.jpg', 'Personenseite') ?>
<h3>Zeiträume: Stammdaten, Lohn und Arbeitszeiten</h3>
<p>Die <b>Stammdaten</b> (Name, Rufname, E-Mail, Telefon, Sprache, Wohnadresse, Lohnkonto/IBAN, AHV-Nr., Tätigkeit, Eintritt und Austritt) und <b>Lohn &amp; Zeiten</b> (Lohn &amp; Abzüge, Spesen, Arbeitszeiten) werden in <b>Zeiträumen</b> geführt – je ein Register. Oben in der Karte stehen die Zeiträume zur Auswahl (z. B. «01.02.2023 – 31.12.2026» und «ab 01.01.2027»); darunter die Werte des gewählten Zeitraums.</p>
<ol><li><b>Neuer Zeitraum</b> → Monat wählen (z. B. Januar 2027) und optional eine Notiz («Lohnerhöhung 2027»).</li>
<li>Der neue Zeitraum übernimmt die bisherigen Werte. Jetzt nur ändern, was neu ist, und <b>Zeitraum speichern</b>. Geänderte Felder sind markiert («bisher: …»).</li>
<li>Der laufende Zeitraum endet automatisch am Vortag – der aktuelle Zeitraum hat nie ein Enddatum.</li>
<li>Bei Lohn &amp; Zeiten: <b>Mitteilung (PDF)</b> erstellt ein Schreiben an die Mitarbeiterin mit «bisher» und «neu» (in ihrer Sprache zusätzlich), <b>Mitteilung mailen</b> schickt es ihr direkt.</li></ol>
<p><b>Abgeschlossene Zeiträume</b> (Ende vor dem laufenden Monat) können nicht mehr geändert werden. Geplante Zeiträume lassen sich löschen. Jede Abrechnung rechnet automatisch mit den Werten ihres Monats; bereits erstellte Abrechnungen bleiben unverändert. Gleich funktionieren unter Einstellungen die <b>Anschrift des Arbeitgebers</b> und die <b>Sozialversicherungssätze</b>.</p>
<h3>Wiederkehrende Positionen</h3>
<p>Im Register «Lohn &amp; Zeiten» erfasst du ausserdem <b>wiederkehrende Zulagen, Abzüge und Spesen</b> mit Zeitraum.</p>
<h3>QR-Code, Karte und A4-Aushang</h3>
<p>In der Karte <b>QR-Code &amp; Erfassungslink</b> wählst du die Sprache und druckst den <b>A4-Aushang</b> (QR-Code, Bildschirmfoto, fünf Schritte) oder die kleine <b>Karte</b>. Geht ein Link verloren: <b>Neuen Link erzeugen</b> – der alte QR-Code funktioniert danach nicht mehr. Mit <b>Link senden</b> (oben auf der Personenseite) oder <b>Per E-Mail senden</b> im Register QR-Code schickst du ihr den persönlichen Link per Mail – in ihrer Sprache, mit dem Tipp, die Seite auf den Home-Bildschirm zu legen.</p>
<div class="hf2"><?= $img('03c-qr.jpg', 'QR-Code mit Sprachwahl') ?><?= $img('03e-aushang.jpg', 'A4-Aushang zum Aufhängen') ?></div>
<h3>Arbeitsvertrag</h3>
<ol><li>In der Karte <b>Arbeitsvertrag</b> Pensum, Einsatztage, Aufgaben, Probezeit, Wohnungsschlüssel und weitere Vereinbarungen ergänzen.</li>
<li><b>Speichern &amp; Vertrag erstellen</b> öffnet das PDF – zweimal ausdrucken und unterschreiben.</li>
<li>Den unterschriebenen Scan mit <b>Unterschriebenen Vertrag hochladen</b> im Fenster ablegen. Er erscheint auch auf der Erfassungsseite unter «Meine Dokumente».</li></ol>
<h3>Schlüssel und Schlüsselquittung</h3>
<p>Im Register <b>Arbeitsvertrag</b> steht die Karte <b>Schlüssel</b>.</p>
<ol><li><b>Schlüssel abgeben</b>: Abgabedatum, dann pro Schlüssel Schlüssel-Nr., Schliessanlage, Bezeichnung (z. B. Haustür) und Anzahl – mit «weiterer Schlüssel» mehrere auf einmal.</li>
<li><b>Erfassen &amp; Quittung erstellen</b>: Die Schlüsselquittung (Abgabe) öffnet sich direkt zum Drucken, Herunterladen oder Mailen und wird – wenn angekreuzt – unter Dokumente (Art «Schlüsselquittung») abgelegt, sichtbar für die Mitarbeiterin.</li>
<li><b>Rückgabe erfassen</b>: Rückgabedatum und die zurückgegebenen Schlüssel ankreuzen. Die Rückgabe-Quittung listet sie auf und zeigt, welche Schlüssel noch bei ihr sind – oder dass alle zurück sind.</li></ol>
<p>Jede Quittung lässt sich über das Dokument-Symbol in der Liste jederzeit neu öffnen. Der Papierkorb ist nur für Fehleingaben gedacht.</p>
<h3>Dokumente der Person</h3>
<p>Auf der Personenseite stehen alle Dokumente der Person. Mit dem Symbol rechts gibst du ein Dokument <b>für sie frei</b> (grüner Hinweis «sichtbar») oder verbirgst es wieder. Verträge sind automatisch freigegeben.</p>
<?= $img('03d-vertrag.jpg', 'Arbeitsvertrag erstellen und ablegen') ?>
</section>

<section class="card" id="month">
<h2>Monatsabrechnung</h2>
<p>Unter <b>Monat</b> wählst du oben die Person und mit den Pfeilen den Monat. Die Karte «Nächster Schritt» sagt, was zu tun ist.</p>
<?= $img('04-monat.jpg', 'Monatsseite') ?>
<h3>Stunden prüfen und erfassen</h3>
<p>Selbst erfasste Einträge erscheinen unter <b>Arbeitszeiten</b> mit dem Namen als Etikett. Fehlt ein Einsatz, trägst du ihn mit <b>Eintragen</b> ein: Datum, Von, Bis – Pause, Stunden direkt, Auslagen mit Quittung und Notiz unter «+».</p>
<h3>Absenzen</h3>
<div class="table-wrap"><table class="small">
<tr><th>Art</th><th>Lohn</th><th>Hinweis</th></tr>
<tr><td>Krankheit</td><td>100 %</td><td>Anspruch nach Zürcher Skala wird angezeigt (1. Dienstjahr 3 Wochen, 2. Jahr 8 Wochen, danach +1 Woche pro Jahr)</td></tr>
<tr><td>Unfall</td><td>80 %</td><td>Die ersten 2 Tage zahlt ihr, danach die Unfallversicherung</td></tr>
<tr><td>Ferien</td><td>0 %</td><td>Beim Stundenlohn mit dem Ferienzuschlag bereits bezahlt</td></tr>
</table></div>
<p>Stunden = was sie an diesem Tag gearbeitet hätte; die App schlägt den Durchschnitt der letzten 6 Monate vor.</p>
<?= $img('05-absenzen.jpg', 'Absenz erfassen') ?>
<h3>Weitere Positionen</h3>
<p>Einmalige Zulagen (z. B. Weihnachtsgeld), Spesen oder Abzüge erfasst du unter <b>Weitere Positionen</b>. Wiederkehrende Positionen erscheinen dort automatisch.</p>
<h3>Abrechnung, Zahlung, bezahlt</h3>
<ol><li>Am Monatsende Zahltag prüfen und <b>Abrechnung erstellen</b> – mit Häkchen geht die Abrechnung per Mail (in ihrer Sprache).</li>
<li>Gleichzeitig bekommen alle Admins einen <b>Bericht</b> mit Zusammenfassung und Abrechnung. Die <b>Zahlungsdatei</b> geht nur an dich, also an die Person, die gerade abrechnet.</li>
<li>Die Zahlungsdatei im E-Banking hochladen (oder auf der Monatsseite herunterladen).</li>
<li>Nach der Ausführung <b>Als bezahlt markieren</b>.</li></ol>
<p>Unter <b>Unterlagen</b> gibt es für jeden Monat Lohnabrechnung, Arbeitszeiten- und Spesenbericht als PDF. Was du als Admin herunterlädst, ist immer auf Deutsch; die Mitarbeiterin erhält ihre Dokumente zweisprachig. Falsche Abrechnung: löschen, korrigieren, neu erstellen.</p>
</section>

<section class="card" id="list">
<h2>Abrechnungen und Vergleich</h2>
<p>Die Seite <b>Abrechnungen</b> hat zwei Register: <b>Abrechnungen</b> (die Liste) und <b>Vergleich</b> (Diagramm). In der Liste stehen alle Abrechnungen, nach Jahr gruppiert. Das aktuelle Jahr ist aufgeklappt, frühere Jahre öffnest du mit einem Klick. Im Kopf jedes Jahres stehen Anzahl, Brutto- und Auszahlungstotal sowie offene Abrechnungen. Übernommene, extern abgerechnete Monate tragen das Kennzeichen «übernommen · bezahlt».</p>
<ul><li><b>Suche</b>: nach Person, Monat, Jahr, Betrag, Zahltag oder Status – passende Jahre gehen automatisch auf. Escape leert die Suche.</li>
<li><b>Zahlungsdatei für markierte</b>: mehrere offene Abrechnungen in eine Datei packen.</li></ul>
<h3>Vergleich mit Diagramm</h3>
<ul><li><b>Jahre übereinander</b>: eine Linie pro Jahr über die zwölf Monate.</li>
<li><b>Monate vergleichen</b>: Säulen pro Monat und Jahr; die Monate wählst du mit den Knöpfen (z. B. nur Januar bis März).</li>
<li><b>Jahressummen</b>: eine Säule pro Jahr.</li></ul>
<p>Oben wählst du den Wert (Brutto, Auszahlung oder Stunden) und schaltest Jahre per Klick ein und aus. Darunter stehen Summe, Durchschnitt pro Monat und die Veränderung zum Vorjahr – gerechnet nur über Monate, die in beiden Jahren abgerechnet sind.</p>
</section>

<section class="card" id="remind">
<h2>Erinnerungen</h2>
<p>Unter Einstellungen → <b>Erinnerungen</b> stellst du ein, wann die App per Mail erinnert:</p>
<ul><li><b>Mitarbeitende</b>: ein paar Tage vor Monatsende die Stunden kontrollieren.</li>
<li><b>Für dich</b>: offene Abrechnungen am Tag X des Folgemonats, Jahresabschluss im Januar, Mail bei neuen Einträgen.</li></ul>
<h3>Eigene Erinnerungen</h3>
<ol><li>Unter <b>Eigene Erinnerungen → Erinnerung hinzufügen</b> wählen, wann: 1. bis 4. oder letzter Wochentag (z. B. <i>letzter Dienstag</i>), ein fester Tag des Monats oder der letzte Tag des Monats.</li>
<li>Uhrzeit (z. B. 12:00), welcher Monat abgerechnet wird (laufender oder Vormonat), Empfänger und optional ein eigener Text.</li>
<li><b>Erinnerung speichern</b> – die Liste zeigt den nächsten Termin. Mit <b>Test</b> kommt sofort eine Beispielmail, mit <b>Pausieren</b> setzt du sie aus.</li></ol>
<p>Die Mail zeigt pro Person die bisherigen Stunden und den ungefähren Lohn, mit Knopf «Jetzt abrechnen». Damit sie pünktlich kommt, muss der Cronjob <b>stündlich</b> laufen (siehe Einstellungen); läuft er seltener, kommt sie beim nächsten Lauf.</p>
</section>

<section class="card" id="emp">
<h2>Erfassungsseite für Mitarbeitende</h2>
<p>Die Mitarbeiterin öffnet ihre Seite über den QR-Code – ohne Passwort, in ihrer Sprache (oben rechts umschaltbar). Am besten legt sie die Seite auf den Home-Bildschirm. Oben stehen ihre Kennzahlen (Stunden diesen Monat, ungefährer Lohn, nächste Ferien oder letzter Lohn), unten wie in einer App die Register <b>Erfassen</b>, <b>Monat</b>, <b>Absenzen</b> und <b>Dokumente</b>. PDFs öffnen sich in einem Fenster mit Drucken und Herunterladen.</p>
<div class="hf-side"><?= $img('05b-handy.jpg', 'Erfassungsseite auf dem Handy (Beispiel)') ?>
<ul><li><b>Heute wie immer</b>: ein Tipp trägt den heutigen Einsatz mit den üblichen Zeiten ein.</li>
<li><b>Stunden erfassen</b>: Datum, Beginn, Ende, Speichern; unter «+» Pause, Auslagen und Bemerkung.</li>
<li><b>Auslagen</b> nur mit Foto der Quittung.</li>
<li><b>Monatsübersicht</b>: Einträge, Total und ungefähre Auszahlung; eigene Einträge der letzten Tage änderbar, solange der Monat nicht abgerechnet ist.</li>
<li><b>Absenzen</b>: Ferien, Krank oder Unfall wählen und den Zeitraum eintragen (z. B. 20.12.–5.1.) – die Arbeitstage erscheinen als Absenz im Monat (Krankheit 100 %, Unfall 80 % Lohn; im Monat anpassbar), und alle Admins bekommen eine Mail. Bei Krankheit und Unfall kann sie ein <b>Arztzeugnis</b> (Foto oder PDF) hochladen, auch später; es liegt dann unter Dokumente (Art «Arztzeugnis») und hängt an der Mail.</li>
<li><b>Meine Dokumente</b>: neuester Lohnausweis, Arbeitsvertrag und alle für sie freigegebenen Dokumente; frühere Lohnausweise eingeklappt.</li>
<li><b>Lohnabrechnungen</b>: die neueste sichtbar, frühere nach Jahr eingeklappt. Alle PDFs zweisprachig (Deutsch und ihre Sprache).</li></ul></div>
</section>

<section class="card" id="regeln">
<h2>Regeln: Absenzen und Richtwerte</h2>
<p>Unter Einstellungen → <b>Absenzen</b> legt ihr fest, wie viel Lohn bei Krankheit und Unfall bezahlt wird: mit oder ohne Krankentaggeldversicherung (Wartefrist, Lohn-%), Skala (Zürcher, Berner, Basler), Anspruch ab Beginn oder nach 3 Monaten, Unfall (Unfalltag + 2 Tage, danach Versicherung oder Weiterzahlung). «Empfehlung Kanton Zürich übernehmen» setzt die Werte nach NAV Zürich und OR.</p>
<p>Bei jeder Person lassen sich diese Werte unter <b>Lohn &amp; Zeiten → Absenzen</b> abweichend festlegen (leer = wie Arbeitgeber). Beim Erfassen einer Absenz schlägt die App das Lohn-% vor – nach Tag der Absenz, Wartefrist und den bereits bezogenen Tagen im Dienstjahr. Im Monat könnt ihr es überschreiben.</p>
<p>Unter Einstellungen → <b>Sozialversicherungen</b> zeigt «Richtwerte und Prüfung» die aktuellen Sätze und Grenzen (AHV, ALV, Steuer, vereinfachtes Verfahren, BVG, Mindestlohn) und prüft eure Einstellungen und Personen dagegen, auch fürs nächste Jahr. Die Kategorie für den Mindestlohn steht bei der Person.</p>
</section>

<section class="card" id="verfahren">
<h2>Vereinfachtes oder ordentliches Verfahren</h2>
<p>Unter Einstellungen → <b>Sozialversicherungen</b> → «Sätze über die Zeit» wählt ihr das <b>Abrechnungsverfahren</b>. Gewechselt wird jeweils auf den 1. Januar – dafür einen neuen Zeitraum ab Januar anlegen.</p>
<ul><li><b>Vereinfacht</b>: Die SVA rechnet AHV und den Steuerabzug (5 %) einmal im Jahr ab. Möglich bis zur Lohngrenze pro Person und für alle zusammen (siehe Richtwerte).</li>
<li><b>Ordentlich</b>: Kein Steuerabzug auf der Lohnabrechnung – die Angestellten versteuern den Lohn mit dem Lohnausweis. Die SVA stellt während des Jahres Akontorechnungen. Diese erfasst ihr auf der Seite <b>Jahr</b> in der Karte «SVA Zürich»; dort steht dann die erwartete Nachzahlung oder Gutschrift. Statt des Formulars mit Steuerabzug gibt es eine <b>Lohnbescheinigung</b> als PDF, und das AHVeasy-Register lässt die Steuerfelder weg.</li></ul>
<p>Nicht berechnet werden die <b>Quellensteuer</b> (für Angestellte ohne Niederlassungsbewilligung C) und das <b>BVG</b> (Pensionskasse ab der Eintrittsschwelle). Braucht ihr eines davon, rechnet die Löhne mit einer anderen Software ab.</p>
</section>

<section class="card" id="spesen">
<h2>Spesen genehmigen</h2>
<p>Spesen, die eine Mitarbeiterin mit Beleg erfasst, sind zuerst <b>zu prüfen</b> und werden erst nach der Genehmigung ausbezahlt. Ihr bekommt dazu eine Mail.</p>
<ul><li>Auf der <b>Übersicht</b> zeigt die Karte <b>Spesen zur Genehmigung</b> alle offenen Spesen mit Belegbild. Ein Klick aufs Bild öffnet den Beleg.</li>
<li><b>Genehmigen</b>: Die Spesen zählen in der Abrechnung, der Beleg wird unter Dokumente (Art «Quittung / Beleg») abgelegt, und die Mitarbeiterin bekommt eine Mail in ihrer Sprache.</li>
<li><b>Ablehnen</b>: mit kurzer Begründung – sie geht per Mail an die Mitarbeiterin und steht bei ihrem Eintrag. Sie kann den Eintrag anpassen und neu einreichen.</li>
<li>Im <b>Monat</b> stehen die gleichen Knöpfe beim Eintrag. Sind beim Abrechnen noch Spesen offen, erscheint ein Hinweis – sie sind dann nicht in der Auszahlung.</li></ul>
<p>Von euch selbst erfasste Spesen gelten automatisch als genehmigt.</p>
</section>

<section class="card" id="year">
<h2>Jahresabschluss im Januar</h2>
<p>Die Seite <b>Jahr</b> hat drei Register: <b>Übersicht</b> (Lohnausweise pro Person, SVA und UVG), <b>Jahresabschluss</b> (Checkliste) und <b>AHVeasy</b> (Werte zum Eintragen). Ab Dezember öffnet die Seite direkt den Jahresabschluss, solange Punkte offen sind. Automatisch geprüfte Punkte haken sich selbst ab, die übrigen hakst du an. Erinnerungen kommen am 5. und – falls noch offen – am 25. Januar.</p>
<?= $img('06-abschluss.jpg', 'Checkliste Jahresabschluss') ?>
<ol><li><b>Alle Monate abgerechnet</b> – automatisch geprüft.</li>
<li><b>Lohnausweise</b> – pro Person «Lohnausweis» (amtliches Formular 11) und «Per Mail senden».</li>
<li><b>SVA: Lohndeklaration in AHVeasy</b> – die Karte «AHVeasy – Lohndeklaration» führt Schritt für Schritt durch die AHVeasy-Masken (Übersicht, Mitarbeiterstamm, Erfassung, Rekapitulation, Kontaktdaten) mit genau den Feldnamen von AHVeasy; ein Klick kopiert einen Wert. Fehlt etwas (z. B. Heimatstaat) oder ist der Dezember noch nicht abgerechnet, erscheint ein Hinweis. Das PDF enthält dasselbe zum Ausdrucken.</li>
<li><b>UVG: Lohnsumme melden</b> – Summe in der Karte «UVG».</li>
<li><b>Sätze und Löhne fürs neue Jahr</b> – unter «Sätze über die Zeit» bzw. bei der Person.</li>
<li><b>Backup</b> nach dem Abschluss.</li></ol>
<?= $img('06b-ahveasy.jpg', 'AHVeasy – Werte zum Eintragen') ?>
</section>

<section class="card" id="pdf">
<h2>PDFs ansehen, drucken, mailen</h2>
<p>Ein Klick auf ein PDF (Lohnabrechnung, Arbeitszeiten, Lohnausweis, Jahresübersicht, Dokument …) öffnet es in einem <b>Fenster</b> statt in einem neuen Tab. Oben stehen:</p>
<ul><li><b>Drucken</b> – druckt direkt aus dem Fenster.</li>
<li><b>Herunterladen</b> – speichert die Datei.</li>
<li><b>Per E-Mail</b> – Empfänger wählen (Vorschläge: Mitarbeitende und Admins) und optional eine Nachricht; das PDF geht als Anhang raus. An eine Mitarbeiterin ist das PDF zweisprachig, sonst Deutsch.</li>
<li>Pfeil-Symbol: doch in neuem Tab öffnen. Mit Ctrl/⌘-Klick öffnet sich ein PDF wie bisher im neuen Tab.</li></ul>
<h3>Sprachen</h3>
<p>Die App kennt <b>Deutsch, Englisch, Französisch, Italienisch, Spanisch und Portugiesisch</b>. Dokumente für Mitarbeitende (Lohnabrechnung, Arbeitszeiten, Spesenabrechnung, Mitteilung, Schlüsselquittung) werden vollständig in der gewählten Sprache erstellt.</p>
<ul><li><b>Mitarbeitende</b>: Seite, Mails und Dokumente in ihrer Sprache (bei der Person unter Stammdaten). Auf ihrer Seite wählt sie die Sprache oben rechts im Auswahlmenü.</li>
<li><b>Admins</b>: unter <b>Mein Konto → Sprache der Dokumente</b>. In dieser Sprache öffnen sich die Dokumente für dich.</li>
<li><b>PDF-Fenster</b>: Oben stellst du jedes Dokument in jede Sprache um. Wählst du beim Mailen eine Mitarbeiterin als Empfängerin, wechselt das Dokument automatisch in ihre Sprache.</li></ul>
<p>Die Oberfläche für Admins, der Arbeitsvertrag, der Lohnausweis (amtliches Formular) und die Jahresunterlagen bleiben auf Deutsch.</p>
</section>

<section class="card" id="more">
<h2>Dokumente, Backup, Sicherheit und Austritt</h2>
<h3>Dokumente</h3>
<p>Unter <b>Dokumente</b> liegen Verträge, Policen, Rechnungen, SVA-Meldungen und mehr als Karten – mit Suche, Filter nach Person und Jahr und Kategorien zum Anklicken. <b>Hochladen</b> öffnet ein Fenster: Dateien hineinziehen oder mit dem Handy fotografieren. Beim Hochladen zu einer Person kannst du ankreuzen, dass sie das Dokument auf ihrer Seite sieht. Die automatisch erstellten Abrechnungen, Lohnausweise und Quittungen sind nach Jahr gruppiert.</p>
<h3>Backup</h3>
<ol><li>Einstellungen → <b>Backup</b>: einschalten, Häufigkeit, Empfänger und <b>Backup-Passwort</b> (mind. 8 Zeichen) festlegen.</li>
<li>Das Backup kommt als verschlüsseltes ZIP (AES-256) mit Datenbank, Dokumenten und Quittungen. Öffnen mit 7-Zip, Keka oder dem Windows-Explorer.</li>
<li>Im selben Register unter <b>Backup jetzt</b>: letztes Backup, <b>Jetzt per Mail senden</b>, <b>Jetzt auf WebDAV sichern</b> und <b>Herunterladen</b>.</li></ol>
<h3>Backup auf Nextcloud (WebDAV)</h3>
<ol><li>In Nextcloud unter <i>Persönliche Einstellungen → Sicherheit</i> ein <b>App-Passwort</b> erstellen. Das normale Passwort funktioniert mit Zwei-Faktor nicht.</li>
<li>Einstellungen → Backup: bei <b>Ziel</b> «WebDAV» oder «Mail und WebDAV» wählen, WebDAV-Adresse, Benutzer, App-Passwort und Ordner eintragen, speichern.</li>
<li><b>Jetzt auf WebDAV sichern</b> klicken – der Ordner wird bei Bedarf angelegt, die Grösse nach dem Upload geprüft.</li>
<li><b>Rotation</b>: Es bleiben die letzten Backups (Standard 14) und dazu das jeweils letzte pro Monat (Standard 12 Monate). Gelöscht werden nur Dateien «Lohn-Backup_Datum.zip» in diesem Ordner.</li>
<li>Klappt es dreimal nacheinander nicht, kommt eine Mail.</li></ol>
<h3>Backup einspielen</h3>
<ol><li>Einstellungen → Backup → <b>Backup einspielen</b>: ZIP wählen, Backup-Passwort eingeben, bestätigen.</li>
<li>Datenbank, Dokumente, Quittungen und Logos werden ersetzt. Der bisherige Stand wird vorher unter <code>data/restore/</code> gesichert (die letzten drei bleiben).</li>
<li>Danach mit den Zugangsdaten aus dem Backup anmelden. Passkeys gelten nur unter derselben Adresse – an einer neuen Adresse mit Passwort anmelden und den Passkey neu einrichten.</li>
<li><b>Neue Installation</b>: Auf der Seite <i>Ersteinrichtung</i> «Oder ein Backup einspielen» öffnen, Setup-Schlüssel aus <code>data/config.php</code>, ZIP und Passwort angeben – kein neues Konto nötig.</li>
<li>Zu gross für den Upload? Auf dem Server: <code>php cli/restore.php Lohn-Backup.zip</code></li></ol>
<h3>Auf einem leeren Hosting wiederherstellen</h3>
<p>Jedes Backup enthält auch das Programm und die Datei <code>recovery.php</code>. Lohnli muss dafür nicht installiert sein.</p>
<ol><li>Im Hosting einen Ordner <code>public</code> anlegen, den Dokumentstamm der Domain darauf setzen, PHP 8.1 oder neuer und https einrichten.</li>
<li><code>recovery.php</code> aus dem ZIP entpacken und zusammen mit dem ganzen ZIP in <code>public</code> legen.</li>
<li><code>https://&lt;Domain&gt;/recovery.php</code> öffnen, Backup wählen, Backup-Passwort eingeben.</li>
<li>Danach löscht die Datei sich selbst und das ZIP. Anmelden und den <b>Cronjob</b> neu einrichten.</li></ol>

<h3>Sicherheit</h3>
<ul><li>Zugang nur für Mitglieder der Authentik-Gruppe, per Passkey oder (falls erlaubt) Passwort; 5 Fehlversuche sperren eine IP-Adresse für 15 Minuten.</li>
<li><b>Zwei-Faktor</b>: unter <b>Mein Konto</b> eine Authenticator-App einrichten (QR-Code scannen, Code eingeben) und die Wiederherstellungscodes aufbewahren. Einstellungen → Anmeldung → «Zwei-Faktor oder Passkey für Admins Pflicht»: Jedes Admin-Konto braucht dann eine Authenticator-App oder einen Passkey, das Passwort allein genügt nicht mehr. Wer noch nichts hat, wählt bei der nächsten Anmeldung eines davon. Handy oder Passkey verloren: mit einem Wiederherstellungscode anmelden oder von einem anderen Admin unter <b>Admins</b> den zweiten Faktor zurücksetzen lassen.</li>
<li>Der Erfassungslink ist persönlich – bei Verlust «Neuen Link erzeugen». Unter <b>QR-Code</b> lässt sich ein <b>Ablaufdatum</b> setzen (z. B. für Aushilfen); danach zeigt der Link eine Fehlerseite, mit einem späteren Datum funktioniert er wieder. Ablaufende Links erscheinen in der Übersicht unter Termine.</li>
<li>Alle Aktionen stehen im <b>Protokoll</b>.</li></ul>
<h3>Austritt einer Person</h3>
<ol><li>Bei der Person <b>Austritt</b> eintragen und speichern – die Checkliste erscheint.</li>
<li>Schlussabrechnung erstellen.</li>
<li>Lohnausweis sofort übergeben.</li>
<li>Austritt der SVA in AHVeasy melden.</li>
<li><b>Arbeitsbestätigung (PDF)</b> übergeben; Wohnungsschlüssel zurück.</li>
<li>Person <b>deaktivieren</b> – ihr Link funktioniert nicht mehr, Abrechnungen bleiben erhalten.</li></ol>
</section>

<section class="card" id="faq">
<h2>Probleme und Lösungen</h2>
<div class="table-wrap"><table class="small">
<tr><th>Situation</th><th>Lösung</th></tr>
<tr><td>Authentik meldet «Kein Zugriff»</td><td>Nicht in der Gruppe oder Gruppenname weicht ab (auch Gross-/Kleinschreibung)</td></tr>
<tr><td>«Liefert keine Gruppen»</td><td>Im Authentik-Provider fehlt der Scope profile</td></tr>
<tr><td>Mails kommen nicht an</td><td>Einstellungen → Mail: SMTP prüfen, Testmail senden; Fehler im Protokoll</td></tr>
<tr><td>Eintrag vergessen</td><td>Monat → Eintragen, oder sie trägt ihn nach (bis zur eingestellten Anzahl Tage)</td></tr>
<tr><td>Erstellte Abrechnung falsch</td><td>Abrechnung löschen, korrigieren, neu erstellen, Mail erneut senden</td></tr>
<tr><td>Neuer Lohn ab Januar</td><td>Person → Lohn &amp; Zeiten → Neuer Zeitraum ab Januar, Werte anpassen, Mitteilung erstellen</td></tr>
<tr><td>QR-Code verloren</td><td>Person → Neuen Link erzeugen, Aushang neu drucken</td></tr>
<tr><td>Backup lässt sich nicht öffnen</td><td>Backup-Passwort verwenden; mit 7-Zip oder Keka öffnen</td></tr>
<tr><td>Backup einspielen: «Datei grösser als der Server erlaubt»</td><td>Auf dem Server <code>php cli/restore.php &lt;Datei&gt;</code> ausführen oder das Upload-Limit erhöhen (<code>public/.user.ini</code>)</td></tr>
<tr><td>Keine Erinnerungen, kein Backup</td><td>Cronjob fehlt; «Letzter Lauf» unter Einstellungen → System prüfen</td></tr>
<tr><td>Eigene Erinnerung kommt zu spät</td><td>Cronjob in Plesk auf stündlich stellen</td></tr>
<tr><td>Neue Adresse, neuer Name, neues Konto ab später</td><td>Person → Stammdaten → Neuer Zeitraum, Werte anpassen, speichern</td></tr>
<tr><td>Zahlungsdatei verloren oder fehlerhaft</td><td>Monat → «Zahlungsdatei erneut» oder unter Abrechnungen herunterladen (alte Datei im eBanking vorher löschen)</td></tr>
<tr><td>Mitarbeiterin sieht ein Dokument nicht</td><td>Person → Dokumente → für sie freigeben</td></tr>
<tr><td>Neue Version</td><td>Läuft automatisch: Änderungen auf GitHub (main) werden per Webhook veröffentlicht</td></tr>
</table></div>
</section>

</div></div>
<?php page_foot();
