/* E-Mail-Tipps: Statusmeldung je nach ?status= (/e-mail-tipps/). Wurzel: [data-email-status] */
(function () {
  var root = document.querySelector("[data-email-status]");
  if (!root) return;
  var text = root.querySelector("[data-email-status-text]");
  if (!text) return;
  var meldungen = {
    bestaetigt: "Danke, Ihre Anmeldung ist bestätigt.",
    abgemeldet: "Sie sind abgemeldet und bekommen keine Tipps mehr.",
    ungueltig: "Dieser Link ist ungültig oder wurde schon verwendet."
  };
  var status = "";
  try { status = new URLSearchParams(window.location.search).get("status") || ""; } catch (e) { return; }
  if (!Object.prototype.hasOwnProperty.call(meldungen, status)) return;
  text.textContent = meldungen[status];
  root.classList.add("email-status--" + status);
})();
