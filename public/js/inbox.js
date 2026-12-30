// I gesti della lista: «Scarica», «Annulla», «No», «Rimetti» e lo swipe che toglie. Ognuno è un modulo dentro un album
// ([data-album]); il programma risponde con l'album com'è adesso, che prende il posto di quello toccato, e il resto
// della pagina non si muove. Le parole stanno tutte nella pagina.
"use strict";

const MAX_WAIT = 15000;
// Sotto questi punti il dito non sta trascinando: è un tocco, o la pagina che scorre.
const DRAG_START = 8;
// Dopo la risposta «Annulla» sta dove stava «Scarica», e dopo un «No» sotto il dito salgono gli album seguenti: per questo
// tempo i tocchi sugli album non valgono, se no il secondo di un doppio tocco farebbe un'altra cosa (S-LIS-11, S-LIS-21).
const SECOND_TAP = 500;

/** Fino a quando un tocco è il secondo di un doppio tocco. */
let secondTapUntil = 0;

/** L'album nuovo, o null se il gesto non è riuscito. */
async function answer(form) {
  try {
    const response = await fetch(form.action, { method: "POST", body: new FormData(form), signal: AbortSignal.timeout(MAX_WAIT) });
    // Mandati a un'altra pagina: è quella per entrare, perché la password è cambiata.
    if (response.redirected) location.reload();
    // Una pagina di errore non ha nessun album dentro.
    const holder = document.createElement("template");
    holder.innerHTML = await response.text();
    return holder.content.querySelector("[data-album]");
  } catch (error) {
    console.error(error);
    return null;
  }
}

async function send(form) {
  const album = form.closest("[data-album]");
  // Un doppio tocco: il primo sta già lavorando.
  if (album.ariaBusy === "true") return;
  album.ariaBusy = "true";
  album.querySelector("[data-failed]")?.remove();

  const fresh = await answer(form);
  if (fresh) {
    album.replaceWith(fresh);
    // Su «Scarica», se c'è: un Invio di troppo non deve finire su «No».
    (fresh.querySelector(".principale") ?? fresh.querySelector("button"))?.focus({ preventScroll: true });
    closeInTime(fresh);
    // Lo swipe non è un tocco: dopo, «Rimetti» risponde subito.
    if (!form.matches("[data-swipe]")) secondTapUntil = performance.now() + SECOND_TAP;
    return;
  }

  album.append(document.getElementById("failed").content.cloneNode(true));
  album.ariaBusy = "false";
  putBack(album.querySelector(".scelto"));
}

/** «Annulla» c'è finché il programma lo accetta (S-LIS-20). */
function closeInTime(album) {
  const form = album.querySelector("[data-for-seconds]");
  if (form) setTimeout(() => form.remove(), form.dataset.forSeconds * 1000);
}

// Vale per i pulsanti e per i link alle recensioni.
document.addEventListener("click", event => {
  if (performance.now() < secondTapUntil && event.target.closest("[data-album]")) event.preventDefault();
});

document.addEventListener("submit", event => {
  if (!event.target.closest("[data-album]")) return;
  event.preventDefault();
  send(event.target);
});

// Lo swipe, con il dito o con il mouse, da una parte o dall'altra: oltre un terzo della riga l'album si toglie.
let drag = null;

function putBack(row) {
  row?.classList.add("torna");
  row?.style.removeProperty("transform");
}

document.addEventListener("pointerdown", event => {
  const row = event.target.closest(".si-toglie");
  if (!row || !event.isPrimary || event.button !== 0) return;
  drag = { row, x: event.clientX, id: event.pointerId, started: false };
  row.classList.remove("torna");
});

document.addEventListener("pointermove", event => {
  if (event.pointerId !== drag?.id) return;
  const moved = event.clientX - drag.x;
  if (!drag.started) {
    if (Math.abs(moved) <= DRAG_START) return;
    drag.started = true;
    drag.row.setPointerCapture(drag.id);
  }
  drag.row.style.transform = `translateX(${moved}px)`;
  drag.row.parentElement.querySelector(".sotto").style.justifyContent = moved < 0 ? "flex-end" : "flex-start";
});

// Senza questo, dopo uno swipe veloce il browser ignora il primo tocco per circa un secondo: «Rimetti» non risponderebbe.
document.addEventListener("touchmove", event => { if (drag?.started) event.preventDefault(); }, { passive: false });

function endDrag(event) {
  if (event.pointerId !== drag?.id) return;
  const { row, x, started } = drag;
  drag = null;
  const isFar = Math.abs(event.clientX - x) > row.offsetWidth / 3;
  if (event.type === "pointerup" && started && isFar) send(row.parentElement.querySelector("[data-swipe]"));
  else putBack(row);
}

document.addEventListener("pointerup", endDrag);
document.addEventListener("pointercancel", endDrag);
