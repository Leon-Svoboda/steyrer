/* Fliesen-Planer (/fliesen-planer/), Plan 15.1. Wurzel: .tool-fliesen. Vanilla JS, keine externen Ressourcen. */
(function () {
  'use strict';

  var root = document.querySelector('.tool-fliesen');
  if (!root) return;
  var canvas = root.querySelector('.tool-fliesen__canvas');
  if (!canvas || !canvas.getContext) return;

  /* ---------- Daten ---------- */
  var AREA = 200;   /* Ausschnitt in cm (2 x 2 m) */
  var TEX = 160;    /* Kantenlänge der Texturvorlage in cm */

  var ORTE = {
    'bad-boden': { name: 'Bad, Boden', view: 'boden' },
    'bad-wand': { name: 'Bad, Wand', view: 'wand' },
    'dusche': { name: 'Dusche', view: 'wand' },
    'kueche': { name: 'Küche', view: 'wand' },
    'wohnraum': { name: 'Wohnraum', view: 'boden' },
    'terrasse': { name: 'Terrasse oder Balkon', view: 'boden' }
  };
  var OPTIK = {
    beton: { name: 'Betonoptik', vari: 0.05 },
    marmor: { name: 'Marmoroptik', vari: 0.03 },
    holz: { name: 'Holzoptik', vari: 0.09 },
    naturstein: { name: 'Natursteinoptik', vari: 0.08 },
    terrazzo: { name: 'Terrazzo', vari: 0.03 },
    einfarbig: { name: 'Einfarbig', vari: 0.02 },
    muster: { name: 'Zementfliese mit Muster', vari: 0.03 },
    cotto: { name: 'Cotto', vari: 0.11 }
  };
  var TON = {
    weiss: { name: 'Weiß', hex: '#E8E6E1' },
    beige: { name: 'Beige', hex: '#D5C6AC' },
    grau: { name: 'Grau', hex: '#A3A5A2' },
    taupe: { name: 'Taupe', hex: '#968A7E' },
    braun: { name: 'Braun', hex: '#7A5B45' },
    anthrazit: { name: 'Anthrazit', hex: '#4A4E50' },
    schwarz: { name: 'Schwarz', hex: '#2B2D2F' }
  };
  var OBERFL = { matt: 'matt', glaenzend: 'glänzend', strukturiert: 'strukturiert (rutschhemmend)' };
  var FORMAT = {
    mosaik: { w: 5, h: 5, txt: 'Mosaik 5 x 5 cm' },
    klein: { w: 20, h: 20, txt: '20 x 20 cm' },
    metro: { w: 15, h: 7.5, txt: 'Metro 7,5 x 15 cm' },
    riemchen: { w: 30, h: 10, txt: 'Riemchen 10 x 30 cm' },
    r3060: { w: 60, h: 30, txt: '30 x 60 cm' },
    r60120: { w: 120, h: 60, txt: '60 x 120 cm' },
    q60: { w: 60, h: 60, txt: '60 x 60 cm' },
    q120: { w: 120, h: 120, txt: '120 x 120 cm' },
    diele: { w: 120, h: 20, txt: '20 x 120 cm' },
    platte: { w: 240, h: 120, txt: 'Großformat 120 x 240 cm' },
    sechseck: { w: 20, h: 20, hex: true, txt: 'Sechseck ca. 20 cm' }
  };
  var MUSTER = {
    raster: { name: 'Raster mit Kreuzfuge', vs: 10 },
    halb: { name: 'Halbverband', vs: 10 },
    drittel: { name: 'Drittelverband', vs: 10 },
    fischgraet: { name: 'Fischgrät', vs: 15 },
    diagonal: { name: 'diagonal verlegt', vs: 15 },
    wild: { name: 'Wilder Verband', vs: 12 },
    gestapelt: { name: 'senkrecht gestapelt', vs: 10 },
    wabe: { name: 'Wabenverband', vs: 12 }
  };
  var FUGE = {
    weiss: { name: 'weiß', hex: '#F0EFEB' },
    hellgrau: { name: 'hellgrau', hex: '#C8CAC7' },
    zementgrau: { name: 'zementgrau', hex: '#8D908E' },
    anthrazit: { name: 'anthrazit', hex: '#474B4D' },
    schwarz: { name: 'schwarz', hex: '#222426' },
    beige: { name: 'beige', hex: '#CDBEA4' }
  };
  var BREITE = { schmal: { name: 'schmal', cm: 0.2 }, normal: { name: 'normal', cm: 0.4 } };

  /* ---------- Hilfsfunktionen ---------- */
  function hashStr(s) {
    var h = 2166136261;
    for (var i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 16777619); }
    return h >>> 0;
  }
  function mulberry(a) {
    return function () {
      a = (a + 0x6D2B79F5) | 0;
      var t = Math.imul(a ^ (a >>> 15), 1 | a);
      t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }
  function makeNoise(rand) {
    var n = 256, g = new Float32Array(n * n);
    for (var i = 0; i < g.length; i++) g[i] = rand();
    return function (x, y) {
      var xi = Math.floor(x), yi = Math.floor(y), xf = x - xi, yf = y - yi;
      xi = ((xi % n) + n) % n; yi = ((yi % n) + n) % n;
      var x1 = (xi + 1) % n, y1 = (yi + 1) % n;
      var a = g[yi * n + xi], b = g[yi * n + x1], c = g[y1 * n + xi], d = g[y1 * n + x1];
      var u = xf * xf * (3 - 2 * xf), v = yf * yf * (3 - 2 * yf);
      return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
    };
  }
  function fbm(noise, x, y, oct) {
    var s = 0, amp = 0.5, f = 1, norm = 0;
    for (var o = 0; o < oct; o++) { s += amp * noise(x * f + o * 17.3, y * f + o * 9.1); norm += amp; amp *= 0.5; f *= 2; }
    return s / norm;
  }
  function rgb(hex) { return [parseInt(hex.substr(1, 2), 16), parseInt(hex.substr(3, 2), 16), parseInt(hex.substr(5, 2), 16)]; }
  function mix(a, b, t) { return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t]; }
  function css(c, alpha) {
    var r = Math.round(c[0]), g = Math.round(c[1]), b = Math.round(c[2]);
    return alpha == null ? 'rgb(' + r + ',' + g + ',' + b + ')' : 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
  }
  function lum(c) { return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255; }
  function mod(a, n) { return ((a % n) + n) % n; }
  function fmt(n, digits) { return n.toLocaleString('de-AT', { minimumFractionDigits: 0, maximumFractionDigits: digits == null ? 1 : digits }); }

  function baseColor(optik, ton) {
    var c = rgb(TON[ton].hex);
    if (optik === 'cotto') c = mix(c, [181, 101, 63], 0.55);
    if (optik === 'holz') c = mix(c, [138, 100, 70], 0.22);
    return c;
  }

  /* ---------- Texturen (prozedural, deterministisch, zwischengespeichert) ---------- */
  var texCache = {};
  function getTexture(optik, ton, surf, d) {
    var key = optik + '|' + ton + '|' + surf + '|' + d;
    if (texCache[key]) return texCache[key];
    var size = Math.max(16, Math.round(TEX * d));
    var c = document.createElement('canvas');
    c.width = c.height = size;
    var x = c.getContext('2d');
    var rand = mulberry(hashStr(optik + ':' + ton));
    var n1 = makeNoise(rand), n2 = makeNoise(rand);
    var base = baseColor(optik, ton);
    var dark = lum(base) < 0.3;
    var img = x.createImageData(size, size), p = img.data;
    for (var py = 0; py < size; py++) {
      var Y = py / d;
      for (var px = 0; px < size; px++) {
        var X = px / d, f = 1, add = 0, nn, t;
        switch (optik) {
          case 'beton':
            f = 1 + (fbm(n1, X / 8, Y / 8, 4) - 0.5) * 0.18 + (rand() - 0.5) * 0.06;
            if (rand() < 0.0015) f -= 0.16;
            break;
          case 'marmor':
            nn = fbm(n1, X / 30, Y / 30, 5);
            t = Math.pow(1 - Math.abs(Math.sin(X * 0.05 + Y * 0.03 + nn * 10)), 12) * 0.28 +
                Math.pow(1 - Math.abs(Math.sin(X * 0.12 - Y * 0.08 + fbm(n2, X / 12, Y / 12, 3) * 12)), 28) * 0.12;
            f = 1.03 + (nn - 0.5) * 0.06;
            if (dark) add = t * 0.5; else f -= t;
            break;
          case 'holz':
            f = 1 + (fbm(n1, X / 40, Y / 1.6, 3) - 0.5) * 0.26 +
                Math.sin(Y * 0.9 + fbm(n2, X / 50, Y / 6, 3) * 8) * 0.06 +
                (n2(X / 3, Y * 2) - 0.5) * 0.06;
            break;
          case 'naturstein':
            f = 1 + (fbm(n1, X / 14, Y / 14, 5) - 0.5) * 0.34 + (n2(X / 1.5, Y / 1.5) - 0.5) * 0.08 + (rand() - 0.5) * 0.03;
            break;
          case 'terrazzo':
            f = 1.02 + (fbm(n1, X / 12, Y / 12, 3) - 0.5) * 0.05 + (rand() - 0.5) * 0.03;
            break;
          case 'muster':
            f = 1 + (fbm(n1, X / 6, Y / 6, 3) - 0.5) * 0.06 + (rand() - 0.5) * 0.03;
            break;
          case 'cotto':
            f = 1 + (fbm(n1, X / 9, Y / 9, 4) - 0.5) * 0.3 + (rand() - 0.5) * 0.05;
            break;
          default: /* einfarbig */
            f = 1 + (fbm(n1, X / 25, Y / 25, 3) - 0.5) * 0.04 + (rand() - 0.5) * 0.015;
        }
        if (surf === 'strukturiert') f += (rand() - 0.5) * 0.09 + (n2(X * 1.5, Y * 1.5) - 0.5) * 0.07;
        var lift = (dark ? (f - 1) * 70 : 0) + add * 255;
        var i = (py * size + px) * 4;
        p[i] = base[0] * f + lift; p[i + 1] = base[1] * f + lift; p[i + 2] = base[2] * f + lift; p[i + 3] = 255;
      }
    }
    x.putImageData(img, 0, 0);
    if (optik === 'terrazzo') {
      x.setTransform(d, 0, 0, d, 0, 0);
      var pal = [mix(base, [255, 255, 255], 0.55), mix(base, [35, 42, 46], 0.5), mix(base, [140, 140, 136], 0.5), [201, 195, 184], mix(base, [181, 101, 63], 0.35)];
      var count = Math.round(TEX * TEX / 2.2);
      for (var k = 0; k < count; k++) {
        var cx = rand() * TEX, cy = rand() * TEX, r = 0.12 + Math.pow(rand(), 3) * 0.9;
        var nv = 3 + Math.floor(rand() * 4), a0 = rand() * 6.283;
        x.fillStyle = css(pal[Math.floor(rand() * pal.length)]);
        x.beginPath();
        for (var v = 0; v < nv; v++) {
          var a = a0 + v / nv * 6.283, rr = r * (0.55 + rand() * 0.6);
          if (v === 0) x.moveTo(cx + Math.cos(a) * rr, cy + Math.sin(a) * rr); else x.lineTo(cx + Math.cos(a) * rr, cy + Math.sin(a) * rr);
        }
        x.closePath(); x.fill();
      }
    }
    texCache[key] = c;
    return c;
  }

  /* ---------- Geometrie der Verlegemuster ---------- */
  function allowedPatterns(fmtKey) {
    var f = FORMAT[fmtKey];
    if (f.hex) return ['wabe'];
    if (fmtKey === 'mosaik') return ['raster', 'halb', 'diagonal'];
    if (f.w === f.h) return ['raster', 'halb', 'drittel', 'diagonal', 'wild'];
    return ['raster', 'halb', 'drittel', 'fischgraet', 'diagonal', 'wild', 'gestapelt'];
  }

  function rows(cw, ch, offFn, ox, oy, x0, x1, y0, y1, tile) {
    var out = [];
    var r0 = Math.floor((y0 - oy) / ch) - 1, r1 = Math.ceil((y1 - oy) / ch) + 1;
    for (var r = r0; r <= r1; r++) {
      var cy = oy + (r + 0.5) * ch, off = offFn(r) * cw;
      var i0 = Math.floor((x0 - ox - off) / cw) - 1, i1 = Math.ceil((x1 - ox - off) / cw) + 1;
      for (var i = i0; i <= i1; i++) out.push({ x: ox + off + (i + 0.5) * cw, y: cy, w: tile.w, h: tile.h, rot: tile.rot });
    }
    return out;
  }
  function rotateAll(list, ang, cx, cy) {
    var c = Math.cos(ang), s = Math.sin(ang);
    for (var i = 0; i < list.length; i++) {
      var t = list[i], dx = t.x - cx, dy = t.y - cy;
      t.x = cx + dx * c - dy * s; t.y = cy + dx * s + dy * c; t.rot += ang;
    }
    return list;
  }

  /* Liefert Fliesen in cm: Mittelpunkt, Länge (lokal x), Breite (lokal y), Drehung. */
  function buildTiles(st, aw, ah, g) {
    var f = FORMAT[st.format], L = f.w, S = f.h;
    var wand = st.view === 'wand';
    var ox = wand ? 0 : aw / 2, oy = wand ? ah : ah / 2;
    var M = Math.max(L, S) + 4, out = [], i, r;
    var x0 = -M, x1 = aw + M, y0 = -M, y1 = ah + M;
    var big = Math.sqrt(aw * aw + ah * ah) / 2 + M;
    var pat = st.muster;

    if (f.hex) {
      var pw = L + g, ph = pw * Math.sqrt(3) / 2, R = L / Math.sqrt(3);
      for (r = Math.floor((y0 - oy) / ph) - 1; r <= Math.ceil((y1 - oy) / ph) + 1; r++) {
        var off = mod(r, 2) ? pw / 2 : 0;
        for (i = Math.floor((x0 - ox - off) / pw) - 1; i <= Math.ceil((x1 - ox - off) / pw) + 1; i++) {
          out.push({ hex: true, x: ox + off + i * pw, y: oy + r * ph, r: R, w: L, h: 2 * R, rot: 0 });
        }
      }
      return out;
    }

    var seedRows = hashStr(st.format + st.view);
    switch (pat) {
      case 'halb':
        return rows(L + g, S + g, function (k) { return mod(k, 2) * 0.5; }, ox, oy, x0, x1, y0, y1, { w: L, h: S, rot: 0 });
      case 'drittel':
        return rows(L + g, S + g, function (k) { return mod(k, 3) / 3; }, ox, oy, x0, x1, y0, y1, { w: L, h: S, rot: 0 });
      case 'wild':
        return rows(L + g, S + g, function (k) {
          var h = mulberry(seedRows + k * 7919)();
          return mod(k * 0.381966 + (h - 0.5) * 0.2, 1);
        }, ox, oy, x0, x1, y0, y1, { w: L, h: S, rot: 0 });
      case 'gestapelt':
        return rows(S + g, L + g, function () { return 0; }, ox, oy, x0, x1, y0, y1, { w: L, h: S, rot: Math.PI / 2 });
      case 'diagonal':
        out = rows(L + g, S + g, function () { return 0; }, aw / 2, ah / 2, aw / 2 - big, aw / 2 + big, ah / 2 - big, ah / 2 + big, { w: L, h: S, rot: 0 });
        return rotateAll(out, Math.PI / 4, aw / 2, ah / 2);
      case 'fischgraet':
        var Lp = L + g, Sp = S + g;
        var N1 = Math.ceil(big * 1.5 / Sp) + 2, N2 = Math.ceil(big * 1.5 / Lp) + 2;
        for (var m = -N1; m <= N1; m++) {
          for (var n = -N2; n <= N2; n++) {
            var tx = m * Sp + n * Lp, ty = m * Sp - n * Lp;
            out.push({ x: tx + Lp / 2, y: ty + Sp / 2, w: L, h: S, rot: 0 });
            out.push({ x: tx + Lp + Sp / 2, y: ty + Sp - Lp / 2, w: L, h: S, rot: Math.PI / 2 });
          }
        }
        rotateAll(out, -Math.PI / 4, 0, 0);
        var res = [];
        for (i = 0; i < out.length; i++) {
          var t = out[i]; t.x += aw / 2; t.y += ah / 2;
          if (t.x > x0 && t.x < x1 && t.y > y0 && t.y < y1) res.push(t);
        }
        return res;
      default: /* raster */
        return rows(L + g, S + g, function () { return 0; }, ox, oy, x0, x1, y0, y1, { w: L, h: S, rot: 0 });
    }
  }

  /* ---------- Zeichnen ---------- */
  function ornament(c, w, h, base) {
    var m = Math.min(w, h), accent = lum(base) > 0.45 ? mix(base, [35, 42, 46], 0.55) : mix(base, [240, 238, 232], 0.6);
    var second = mix(base, accent, 0.45);
    var reps = Math.max(1, Math.round(Math.max(w, h) / m));
    for (var k = 0; k < reps; k++) {
      c.save();
      if (w >= h) c.translate(-w / 2 + m * (k + 0.5), 0); else c.translate(0, -h / 2 + m * (k + 0.5));
      var q = m / 2;
      c.fillStyle = css(accent);
      for (var cx = -1; cx <= 1; cx += 2) for (var cy = -1; cy <= 1; cy += 2) {
        c.beginPath(); c.arc(cx * q, cy * q, m * 0.26, 0, Math.PI * 2); c.fill();
      }
      c.fillStyle = css(second);
      c.beginPath(); c.moveTo(0, -m * 0.34); c.lineTo(m * 0.34, 0); c.lineTo(0, m * 0.34); c.lineTo(-m * 0.34, 0); c.closePath(); c.fill();
      c.fillStyle = css(accent);
      c.beginPath(); c.arc(0, 0, m * 0.1, 0, Math.PI * 2); c.fill();
      c.strokeStyle = css(accent); c.lineWidth = m * 0.03;
      c.strokeRect(-q + m * 0.06, -q + m * 0.06, m - m * 0.12, m - m * 0.12);
      c.restore();
    }
  }

  function hexPath(c, R) {
    c.beginPath();
    for (var k = 0; k < 6; k++) {
      var a = Math.PI / 2 + k * Math.PI / 3;
      if (k === 0) c.moveTo(Math.cos(a) * R, Math.sin(a) * R); else c.lineTo(Math.cos(a) * R, Math.sin(a) * R);
    }
    c.closePath();
  }

  /* opts: aw, ah (cm), maxD, flat (Farbe), grout (Farbe), groutCm */
  function draw(cv, st, opts) {
    opts = opts || {};
    var aw = opts.aw || AREA, ah = opts.ah || AREA;
    var cssW = cv.clientWidth || 300;
    var dpr = Math.min(window.devicePixelRatio || 1, 3);
    var W = Math.max(1, Math.round(cssW * dpr)), H = Math.max(1, Math.round(cssW * ah / aw * dpr));
    if (cv.width !== W) cv.width = W;
    if (cv.height !== H) cv.height = H;
    var c = cv.getContext('2d');
    var s = W / aw;
    var d = Math.max(0.5, Math.round(Math.min(s, opts.maxD || 4) * 4) / 4);
    var g = opts.groutCm != null ? opts.groutCm : BREITE[st.breite].cm;
    var e = Math.max(0, (0.9 / s - g) / 2); /* Fuge mind. knapp 1 Bildpunkt sichtbar */

    c.setTransform(1, 0, 0, 1, 0, 0);
    c.fillStyle = opts.grout || FUGE[st.fuge].hex;
    c.fillRect(0, 0, W, H);
    c.setTransform(s, 0, 0, s, 0, 0);

    var base = baseColor(st.optik, st.ton);
    var tex = opts.flat ? null : getTexture(st.optik, st.ton, st.oberflaeche, d);
    var rand = mulberry(hashStr([st.optik, st.ton, st.format, st.muster, st.view, aw].join('|')));
    var vari = opts.flat ? 0 : OPTIK[st.optik].vari;
    var tiles = buildTiles(st, aw, ah, g);
    var gloss = !opts.flat && st.oberflaeche === 'glaenzend';

    for (var i = 0; i < tiles.length; i++) {
      var t = tiles[i];
      var bw = t.hex ? 2 * t.r : t.w, bh = t.hex ? 2 * t.r : t.h;
      var reach = Math.max(bw, bh) / 1.4;
      var r1 = rand(), r2 = rand(), r3 = rand();
      if (t.x < -reach || t.y < -reach || t.x > aw + reach || t.y > ah + reach) continue;
      c.save();
      c.translate(t.x, t.y);
      c.rotate(t.rot);
      if (t.hex) hexPath(c, t.r - e * 1.15);
      else { c.beginPath(); c.rect(-t.w / 2 + e, -t.h / 2 + e, t.w - 2 * e, t.h - 2 * e); }
      c.clip();
      if (tex) {
        var sw = Math.min(bw, TEX), sh = Math.min(bh, TEX);
        c.drawImage(tex, r1 * (TEX - sw) * d, r2 * (TEX - sh) * d, sw * d, sh * d, -bw / 2, -bh / 2, bw, bh);
      } else {
        c.fillStyle = opts.flat || css(base);
        c.fillRect(-bw / 2, -bh / 2, bw, bh);
      }
      if (vari) {
        var v = (r3 - 0.5) * 2 * vari;
        c.fillStyle = v > 0 ? 'rgba(255,255,255,' + v.toFixed(3) + ')' : 'rgba(0,0,0,' + (-v).toFixed(3) + ')';
        c.fillRect(-bw / 2, -bh / 2, bw, bh);
      }
      if (!opts.flat && st.optik === 'muster' && !t.hex) ornament(c, t.w, t.h, base);
      if (gloss) {
        var gr = c.createLinearGradient(-bw / 2, -bh / 2, bw / 2, bh / 2);
        gr.addColorStop(0, 'rgba(255,255,255,0)');
        gr.addColorStop(0.42, 'rgba(255,255,255,0.13)');
        gr.addColorStop(0.5, 'rgba(255,255,255,0.03)');
        gr.addColorStop(1, 'rgba(255,255,255,0)');
        c.fillStyle = gr;
        c.fillRect(-bw / 2, -bh / 2, bw, bh);
      }
      if (!opts.flat && Math.min(bw, bh) * s > 8) {
        c.lineWidth = 1.5 / s;
        c.strokeStyle = 'rgba(0,0,0,0.10)';
        c.stroke();
      }
      c.restore();
    }
    if (gloss) {
      var rg = c.createRadialGradient(aw * 0.3, ah * 0.22, 0, aw * 0.3, ah * 0.22, aw * 0.75);
      rg.addColorStop(0, 'rgba(255,255,255,0.16)');
      rg.addColorStop(1, 'rgba(255,255,255,0)');
      c.fillStyle = rg;
      c.fillRect(0, 0, aw, ah);
    }
  }

  /* ---------- Zustand ---------- */
  var viewManual = false;
  var view = 'boden';
  function val(name) {
    var el = root.querySelector('input[name="fp-' + name + '"]:checked');
    return el ? el.value : null;
  }
  function state() {
    var st = {
      ort: val('ort') || 'bad-boden', optik: val('optik') || 'beton', ton: val('ton') || 'grau',
      oberflaeche: val('oberflaeche') || 'matt', format: val('format') || 'q60', muster: val('muster') || 'raster',
      fuge: val('fuge') || 'hellgrau', breite: val('breite') || 'schmal', view: view
    };
    var ok = allowedPatterns(st.format);
    if (ok.indexOf(st.muster) < 0) st.muster = ok[0];
    return st;
  }
  function summary(st) {
    return OPTIK[st.optik].name + ' in ' + TON[st.ton].name + ', ' + FORMAT[st.format].txt + ', ' + MUSTER[st.muster].name +
      ', ' + OBERFL[st.oberflaeche] + '; Fuge ' + FUGE[st.fuge].name + ', ' + BREITE[st.breite].name;
  }

  /* ---------- Elemente ---------- */
  var steps = Array.prototype.slice.call(root.querySelectorAll('[data-fp-step]'));
  var LAST = 5;
  var current = 1;
  var countEl = root.querySelector('.tool-fliesen__count');
  var fillEl = root.querySelector('.tool-fliesen__fill');
  var btnBack = root.querySelector('[data-fp-back]');
  var btnNext = root.querySelector('[data-fp-next]');
  var btnRestart = root.querySelector('[data-fp-restart]');
  var liveEl = root.querySelector('.tool-fliesen__live');
  var captionEl = root.querySelector('.tool-fliesen__caption');
  var sumEl = root.querySelector('.tool-fliesen__summary');
  var areaInput = root.querySelector('#fp-flaeche');
  var needEl = root.querySelector('.tool-fliesen__need');
  var leadLink = root.querySelector('[data-fp-anfrage]');
  var printBtn = root.querySelector('[data-fp-print]');
  var printImg = root.querySelector('.tool-fliesen__printimg');
  var printSum = root.querySelector('.tool-fliesen__printsum');
  var printNeed = root.querySelector('.tool-fliesen__printneed');
  var patHint = root.querySelector('.tool-fliesen__pathint');
  var ortHint = root.querySelector('.tool-fliesen__orthint');
  var viewBtns = Array.prototype.slice.call(root.querySelectorAll('[data-fp-view]'));

  function track(ev, extra) {
    window.dataLayer = window.dataLayer || [];
    var o = { event: ev, tool: 'fliesen-planer' };
    if (extra) for (var k in extra) o[k] = extra[k];
    window.dataLayer.push(o);
  }
  var started = false, completed = false;
  function start() { if (!started) { started = true; track('tool_start'); } }

  /* ---------- Rechner ---------- */
  function needText(st) {
    if (!areaInput) return '';
    var raw = (areaInput.value || '').replace(/\s/g, '').replace(',', '.');
    var a = parseFloat(raw);
    if (!raw) return '';
    if (!(a > 0) || a > 2000) return 'Bitte geben Sie die Fläche als Zahl in Quadratmetern ein, zum Beispiel 8,5.';
    var vs = MUSTER[st.muster].vs;
    var need = Math.ceil(a * (1 + vs / 100) * 10) / 10;
    var f = FORMAT[st.format];
    var txt = 'Bei ' + fmt(a) + ' m² und ' + MUSTER[st.muster].name + ' rechnen Sie mit rund ' + fmt(need) + ' m² Fliesen (' + vs + ' % Verschnitt als Richtwert).';
    if (st.format === 'mosaik') txt += ' Mosaik wird meist auf Netzen geliefert; die genaue Menge klären wir beim Aufmaß.';
    else {
      var tileArea = f.hex ? Math.sqrt(3) / 2 * f.w * f.w : f.w * f.h;
      var n = Math.ceil(need * 10000 / tileArea);
      if (f.hex) txt += ' Das sind etwa ' + fmt(n, 0) + ' Sechseckfliesen mit ca. 20 cm Breite.';
      else txt += ' Das sind etwa ' + fmt(n, 0) + (n === 1 ? ' Fliese' : ' Fliesen') + ' im Format ' + f.txt.replace(/^(Metro|Riemchen|Großformat) /, '') + '.';
    }
    return txt;
  }
  function needArea() {
    var a = parseFloat((areaInput && areaInput.value || '').replace(/\s/g, '').replace(',', '.'));
    return a > 0 && a <= 2000 ? a : 0;
  }

  /* ---------- Aktualisieren ---------- */
  var raf = 0;
  function schedule() {
    if (raf) return;
    raf = requestAnimationFrame(function () { raf = 0; update(); });
  }
  function update() {
    var st = state();
    draw(canvas, st, {});
    var sum = summary(st);
    var wand = st.view === 'wand';
    if (captionEl) captionEl.textContent = (wand ? 'Ansicht Wand, Ausschnitt 2 m breit und 2 m hoch' : 'Draufsicht Boden, Ausschnitt 2 x 2 m') + ', maßstäblich gezeichnet.';
    canvas.setAttribute('aria-label', 'Vorschau ' + (wand ? 'Wand' : 'Boden') + ', Ausschnitt 2 x 2 Meter: ' + sum);
    if (liveEl) liveEl.textContent = sum + '.';
    if (sumEl) sumEl.textContent = sum + '.';
    var nt = needText(st);
    if (needEl) needEl.textContent = nt;
    if (printSum) printSum.textContent = sum + '. Einsatzort: ' + ORTE[st.ort].name + '.';
    if (printNeed) printNeed.textContent = nt;
    if (leadLink) {
      var a = needArea();
      var notiz = 'Fliesen-Planer: ' + sum + '. Einsatzort: ' + ORTE[st.ort].name + '.';
      if (a) notiz += ' Fläche ca. ' + fmt(a) + ' m², Bedarf als Richtwert ca. ' + fmt(Math.ceil(a * (1 + MUSTER[st.muster].vs / 100) * 10) / 10) + ' m².';
      leadLink.setAttribute('href', '/kontakt/?leistung=fliesen&notiz=' + encodeURIComponent(notiz) + '#anfrage');
    }
    viewBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-fp-view') === st.view ? 'true' : 'false'); });
    swatches(st);
  }

  /* Muster passend zum Format freigeben */
  function syncPatterns() {
    var fmtKey = val('format') || 'q60';
    var ok = allowedPatterns(fmtKey);
    var inputs = root.querySelectorAll('input[name="fp-muster"]');
    var cur = val('muster'), switched = false;
    for (var i = 0; i < inputs.length; i++) {
      var on = ok.indexOf(inputs[i].value) >= 0;
      inputs[i].disabled = !on;
      inputs[i].closest('.choice').classList.toggle('is-off', !on);
    }
    if (!FORMAT[fmtKey].hex && ok.indexOf(cur) < 0) {
      var r = root.querySelector('input[name="fp-muster"][value="raster"]');
      if (r) { r.checked = true; switched = cur !== null; }
    }
    if (patHint) {
      if (FORMAT[fmtKey].hex) patHint.textContent = 'Sechseckfliesen werden im Wabenverband verlegt. Hier müssen Sie nichts auswählen.';
      else if (switched) patHint.textContent = 'Dieses Muster ist für das gewählte Format nicht üblich. Die Vorschau zeigt deshalb ein Raster.';
      else if (ok.length < 7) patHint.textContent = 'Ausgegraute Muster passen nicht zum gewählten Format.';
      else patHint.textContent = '';
    }
  }
  function syncOrt() {
    var o = val('ort') || 'bad-boden';
    if (!viewManual) view = ORTE[o].view;
    if (ortHint) {
      if (o === 'dusche') ortHint.textContent = 'Für die Dusche empfehlen wir eine rutschhemmende Oberfläche am Boden. Die Abdichtung darunter ist mindestens so wichtig wie die Fliese.';
      else if (o === 'terrasse') ortHint.textContent = 'Im Freien braucht es frostsichere und rutschhemmende Fliesen sowie ein sauberes Gefälle, damit Wasser abläuft.';
      else ortHint.textContent = '';
    }
  }

  /* ---------- Vorschaubilder in den Auswahl-Kacheln ---------- */
  var swCache = {};
  function swatches(st) {
    var step = steps[current - 1];
    if (!step) return;
    var list = step.querySelectorAll('canvas[data-sw]');
    for (var i = 0; i < list.length; i++) {
      var cv = list[i], parts = cv.getAttribute('data-sw').split(':'), type = parts[0], v = parts[1];
      var s2 = { optik: st.optik, ton: st.ton, oberflaeche: 'matt', format: 'r3060', muster: 'raster', fuge: 'hellgrau', breite: 'schmal', view: 'wand' };
      var opts = { aw: 90, ah: 45, maxD: 1.5 };
      if (type === 'optik') s2.optik = v;
      else if (type === 'ton') s2.ton = v;
      else if (type === 'muster') {
        s2.format = v === 'drittel' || v === 'wild' ? 'riemchen' : 'r3060';
        s2.muster = v; s2.view = 'boden';
        opts = { aw: v === 'drittel' || v === 'wild' ? 100 : 240, ah: v === 'drittel' || v === 'wild' ? 50 : 120, flat: '#E4E2DC', grout: '#5F6769' };
        opts.groutCm = opts.aw / 70;
      } else if (type === 'fuge') {
        s2.format = 'klein'; s2.ton = st.ton; s2.optik = 'einfarbig';
        opts = { aw: 90, ah: 45, flat: css(baseColor('einfarbig', st.ton)), grout: FUGE[v].hex, groutCm: 2.2 };
      } else continue;
      var key = JSON.stringify(s2) + (cv.clientWidth || 0);
      if (swCache[i + type + v] === key) continue;
      swCache[i + type + v] = key;
      draw(cv, s2, opts);
    }
  }

  /* ---------- Schritte ---------- */
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function showStep(n, focus) {
    current = n;
    steps.forEach(function (s) { s.hidden = Number(s.getAttribute('data-fp-step')) !== n; });
    var done = n > LAST;
    if (countEl) countEl.textContent = done ? 'Ihre Auswahl ist fertig' : 'Schritt ' + n + ' von ' + LAST;
    if (fillEl) fillEl.style.transform = 'scaleX(' + Math.min(n, LAST) / LAST + ')';
    if (btnBack) btnBack.hidden = n === 1;
    if (btnNext) { btnNext.hidden = done; btnNext.textContent = n === LAST ? 'Ergebnis anzeigen' : 'Weiter'; }
    if (btnRestart) btnRestart.hidden = !done;
    if (done && !completed) { completed = true; track('tool_complete', { auswahl: summary(state()) }); }
    swatches(state());
    if (focus) {
      var q = steps[n - 1] && steps[n - 1].querySelector('.tool-fliesen__q');
      if (q) q.focus({ preventScroll: true });
      var top = root.querySelector('.tool-fliesen__progress');
      if (top) {
        var rect = top.getBoundingClientRect();
        if (rect.top < 80 || rect.top > window.innerHeight * 0.7) {
          var stage = window.matchMedia('(max-width: 959px)').matches ? root.querySelector('.tool-fliesen__preview') : null;
          var off = stage ? stage.getBoundingClientRect().height + 90 : 110;
          window.scrollTo({ top: window.pageYOffset + rect.top - off, behavior: reduce ? 'auto' : 'smooth' });
        }
      }
    }
  }

  root.addEventListener('change', function (ev) {
    var t = ev.target;
    if (!t || !t.name) return;
    start();
    if (t.name === 'fp-ort') syncOrt();
    if (t.name === 'fp-format') syncPatterns();
    if (t.name === 'fp-muster' && patHint && !FORMAT[val('format') || 'q60'].hex) syncPatterns();
    schedule();
  });
  if (areaInput) {
    areaInput.addEventListener('input', function () { start(); schedule(); });
    areaInput.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); schedule(); } });
  }
  root.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && ev.target && ev.target.type === 'radio' && current <= LAST) {
      ev.preventDefault(); start(); showStep(current + 1, true);
    }
  });
  if (btnNext) btnNext.addEventListener('click', function () { start(); if (current <= LAST) showStep(current + 1, true); });
  if (btnBack) btnBack.addEventListener('click', function () { if (current > 1) showStep(current - 1, true); });
  if (btnRestart) btnRestart.addEventListener('click', function () { showStep(1, true); });
  viewBtns.forEach(function (b) {
    b.addEventListener('click', function () { start(); viewManual = true; view = b.getAttribute('data-fp-view'); schedule(); });
  });
  if (leadLink) leadLink.addEventListener('click', function () { track('tool_anfrage', { auswahl: summary(state()) }); });

  function preparePrint() {
    update();
    if (printImg) { try { printImg.src = canvas.toDataURL('image/png'); } catch (e) { /* ignorieren */ } }
  }
  if (printBtn) printBtn.addEventListener('click', function () { preparePrint(); track('tool_print'); window.print(); });
  window.addEventListener('beforeprint', preparePrint);

  /* Neuzeichnen bei Größenänderung */
  var lastW = 0;
  function onResize() {
    var w = canvas.clientWidth;
    if (w && w !== lastW) { lastW = w; swCache = {}; schedule(); }
  }
  if (window.ResizeObserver) new ResizeObserver(onResize).observe(canvas);
  window.addEventListener('resize', onResize);

  /* Start */
  root.classList.add('is-ready');
  syncOrt();
  syncPatterns();
  showStep(1, false);
  lastW = canvas.clientWidth;
  update();
})();
