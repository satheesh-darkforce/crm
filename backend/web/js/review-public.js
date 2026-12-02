/* Public review page (from ReviewHub). Config in window.RH, set by views/review-page/view.php. */
(function () {
  "use strict";
  var RH = window.RH;
  var LABELS = {
    1: "We're sorry. Please tell us what went wrong.",
    2: "We're sorry. Tell us how we can do better.",
    3: "Thank you. What could we improve?",
    4: "Glad you're happy with the work!",
    5: "Wonderful, thank you so much!"
  };
  var rating = 0, services = [], topicsUsed = [];
  var $ = function (id) { return document.getElementById(id); };
  var ta = $("review");

  // personal link from the CRM: the customer is known
  if (RH.customer) {
    ["hName", "lName"].forEach(function (id) { if ($(id) && RH.customer.name) $(id).value = RH.customer.name; });
    if ($("lPhone") && RH.customer.phone) $("lPhone").value = RH.customer.phone;
  }

  // stars
  var path = "M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.6 9.4l6.5-.9z";
  for (var i = 1; i <= 5; i++) (function (v) {
    var b = document.createElement("button");
    b.type = "button"; b.className = "star"; b.id = "star" + v;
    b.setAttribute("role", "radio"); b.setAttribute("aria-checked", "false");
    b.setAttribute("aria-label", v + (v === 1 ? " star" : " stars"));
    b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + path + '"/></svg>';
    b.addEventListener("click", function () { setRating(v); });
    b.addEventListener("mouseenter", function () { paint(v); });
    b.addEventListener("mouseleave", function () { paint(rating); });
    $("stars").appendChild(b);
  })(i);

  function paint(n) { for (var i = 1; i <= 5; i++) $("star" + i).classList.toggle("lit", i <= n); }
  function setRating(v) {
    rating = v; paint(v);
    for (var i = 1; i <= 5; i++) $("star" + i).setAttribute("aria-checked", String(i === v));
    $("rateLabel").textContent = LABELS[v];
    if ($("svcSec")) $("svcSec").hidden = false;
    $("highSec").hidden = v < 4;
    $("lowSec").hidden = v >= 4;
    $("s1").className = "done"; $("s2").className = "on";
  }

  function chips(list, box, cls, onTap) {
    if (!box) return;
    list.forEach(function (label) {
      var c = document.createElement("button");
      c.type = "button"; c.className = "chip " + cls; c.textContent = label;
      c.setAttribute("aria-pressed", "false");
      c.addEventListener("click", function () { onTap(c, label); });
      box.appendChild(c);
    });
  }
  chips(RH.services, $("svcChips"), "svc", function (c, label) {
    var on = c.getAttribute("aria-pressed") !== "true";
    c.setAttribute("aria-pressed", String(on));
    services = on ? services.concat(label) : services.filter(function (s) { return s !== label; });
  });
  chips(RH.topics, $("topicChips"), "topic", function (c, label) {
    var line = label + ": ";
    if (ta.value.indexOf(line) === -1) ta.value = (ta.value.trim() ? ta.value.replace(/\s+$/, "") + "\n" : "") + line;
    if (topicsUsed.indexOf(label) === -1) topicsUsed.push(label);
    c.setAttribute("aria-pressed", "true");
    ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length);
  });

  // drop topic headings the customer left unfinished
  function cleanReview() {
    return ta.value.split("\n").filter(function (l) {
      var t = l.trim();
      return t && !RH.topics.some(function (x) { return t === x + ":"; });
    }).join("\n").trim();
  }

  function copy(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text).then(function () { return true; }, function () { return fallback(text); });
      }
    } catch (e) {}
    return Promise.resolve(fallback(text));
  }
  function fallback(text) {
    try {
      var t = document.createElement("textarea");
      t.value = text; t.setAttribute("readonly", ""); t.style.cssText = "position:fixed;top:0;opacity:0";
      document.body.appendChild(t); t.select();
      var ok = document.execCommand("copy"); document.body.removeChild(t); return ok;
    } catch (e) { return false; }
  }

  var tt;
  function toast(msg) {
    var t = $("toast"); t.textContent = msg; t.hidden = false;
    clearTimeout(tt); tt = setTimeout(function () { t.hidden = true; }, 3500);
  }

  function send(extra) {
    var body = {
      slug: RH.slug, branch: RH.branch, token: RH.token || "", rating: rating, services: services,
      website: $("website").value
    };
    for (var k in extra) body[k] = extra[k];
    return fetch(RH.submit, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": RH.csrf, "Accept": "application/json" },
      body: JSON.stringify(body),
      credentials: "same-origin"
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: "Something went wrong. Please try again." }; });
    });
  }

  function finish(title, text) {
    $("form").hidden = true; $("doneSec").hidden = false;
    $("doneTitle").textContent = title; $("doneText").textContent = text;
    $("s2").className = "done"; $("s3").className = "on";
    window.scrollTo(0, 0);
  }

  $("form").addEventListener("submit", function (e) {
    e.preventDefault();
    if (!rating) { toast("Please tap a star first."); return; }
    var btn = rating >= 4 ? $("goHigh") : $("goLow");
    if (btn.disabled) return;

    if (rating >= 4) {
      var text = cleanReview();
      var copying = text ? copy(text) : Promise.resolve(false); // copy inside the tap, before any waiting
      btn.disabled = true;
      send({ message: text, topics: topicsUsed, customer_name: $("hName").value }).then(function (res) {
        if (!res.ok) { btn.disabled = false; toast(res.error || "Something went wrong. Please try again."); return; }
        copying.then(function (copied) {
          if (text) {
            $("copybox").textContent = text; $("copyWrap").hidden = false;
          }
          if (res.google_url) {
            $("googleBtn").href = res.google_url; $("googleBtn").hidden = false;
            finish(copied ? "Review copied" : "Thank you!",
              copied ? "Opening Google… tap the stars, then paste your review." : "Opening Google… tap the stars and share a few words.");
            setTimeout(function () { window.location.href = res.google_url; }, 900);
          } else {
            finish("Thank you!", "Your review has been received.");
          }
        });
      }, function () { btn.disabled = false; toast("No connection. Please try again."); });
    } else {
      var msg = $("msg").value.trim();
      if (msg.length < 5) { toast("Please tell us what went wrong."); $("msg").focus(); return; }
      btn.disabled = true;
      send({
        message: msg, customer_name: $("lName").value, customer_phone: $("lPhone").value, project_name: $("lProject").value
      }).then(function (res) {
        if (!res.ok) { btn.disabled = false; toast(res.error || "Something went wrong. Please try again."); return; }
        finish("Thank you for telling us", "Our team has your message and will contact you soon to put things right.");
        if (res.google_url) { $("googleLow").href = res.google_url; $("googleLow").hidden = false; }
      }, function () { btn.disabled = false; toast("No connection. Please try again."); });
    }
  });

  $("copyAgain").addEventListener("click", function () {
    copy($("copybox").textContent).then(function (ok) { toast(ok ? "Copied." : "Press and hold the text to copy it."); });
  });
})();
