// Genera un SVG QR (ISO/IEC 18004, modo Byte, ECC nivel M, versiones 1-4)
window.createQrSvg = function createQrSvg(text, sizePx = 180) {
  const bytes = Array.from(new TextEncoder().encode(String(text)));

  // [version, size, totalCodewords, ecPerBlock, numBlocks, dataCodewords, alignCoords] para nivel M
  const VERSIONS = [
    [1, 21, 26, 10, 1, 16, []],
    [2, 25, 44, 16, 1, 28, [6, 18]],
    [3, 29, 70, 26, 1, 44, [6, 22]],
    [4, 33, 100, 18, 2, 64, [6, 26]],
  ];

  // Buscar versión donde quepa: 4 bits modo + 8 bits longitud + 8*len datos + terminador
  let spec = null;
  for (const v of VERSIONS) {
    const capBytes = v[5] - 2;
    if (bytes.length <= capBytes) {
      spec = v;
      break;
    }
  }
  if (!spec) {
    spec = VERSIONS[VERSIONS.length - 1];
  }

  const [version, size, , ecPerBlock, numBlocks, dataCodewords, alignCoords] = spec;

  // Tablas GF(256) con polinomio 0x11d
  const EXP = new Uint8Array(512);
  const LOG = new Uint8Array(256);
  let x = 1;
  for (let i = 0; i < 255; i += 1) {
    EXP[i] = x;
    EXP[i + 255] = x;
    LOG[x] = i;
    x <<= 1;
    if (x & 0x100) x ^= 0x11d;
  }

  function gfMul(a, b) {
    if (a === 0 || b === 0) return 0;
    return EXP[LOG[a] + LOG[b]];
  }

  function rsGenerator(degree) {
    let poly = [1];
    for (let i = 0; i < degree; i += 1) {
      const next = new Array(poly.length + 1).fill(0);
      for (let j = 0; j < poly.length; j += 1) {
        next[j] ^= poly[j];
        next[j + 1] ^= gfMul(poly[j], EXP[i]);
      }
      poly = next;
    }
    return poly;
  }

  function rsEncode(data, ecLen) {
    const gen = rsGenerator(ecLen);
    const res = new Array(data.length + ecLen).fill(0);
    for (let i = 0; i < data.length; i += 1) res[i] = data[i];
    for (let i = 0; i < data.length; i += 1) {
      const factor = res[i];
      if (factor !== 0) {
        for (let j = 0; j < gen.length; j += 1) {
          res[i + j] ^= gfMul(gen[j], factor);
        }
      }
    }
    return res.slice(data.length);
  }

  // Codificar flujo de bits
  const bits = [];
  const pushBits = (val, len) => {
    for (let i = len - 1; i >= 0; i -= 1) {
      bits.push((val >> i) & 1);
    }
  };

  const maxPayloadBytes = Math.min(bytes.length, dataCodewords - 2);
  pushBits(0b0100, 4); // Modo Byte
  pushBits(maxPayloadBytes, 8);
  for (let i = 0; i < maxPayloadBytes; i += 1) {
    pushBits(bytes[i], 8);
  }
  const totalDataBits = dataCodewords * 8;
  const terminatorLen = Math.min(4, totalDataBits - bits.length);
  pushBits(0, terminatorLen);
  while (bits.length % 8 !== 0) bits.push(0);

  const codewords = [];
  for (let i = 0; i < bits.length; i += 8) {
    let byte = 0;
    for (let b = 0; b < 8; b += 1) byte = (byte << 1) | bits[i + b];
    codewords.push(byte);
  }
  const pads = [0xec, 0x11];
  let padIdx = 0;
  while (codewords.length < dataCodewords) {
    codewords.push(pads[padIdx % 2]);
    padIdx += 1;
  }

  // Bloques y ECC
  const blockSize = Math.floor(dataCodewords / numBlocks);
  const dataBlocks = [];
  const ecBlocks = [];
  for (let b = 0; b < numBlocks; b += 1) {
    const slice = codewords.slice(b * blockSize, (b + 1) * blockSize);
    dataBlocks.push(slice);
    ecBlocks.push(rsEncode(slice, ecPerBlock));
  }

  const finalBytes = [];
  for (let i = 0; i < blockSize; i += 1) {
    for (let b = 0; b < numBlocks; b += 1) finalBytes.push(dataBlocks[b][i]);
  }
  for (let i = 0; i < ecPerBlock; i += 1) {
    for (let b = 0; b < numBlocks; b += 1) finalBytes.push(ecBlocks[b][i]);
  }

  const allBits = [];
  for (const b of finalBytes) pushBits(b, 8);
  const remainderBits = version === 1 ? 0 : 7;
  for (let i = 0; i < remainderBits; i += 1) allBits.push(0);

  // Construir matriz base y mapa de funciones
  const modules = Array.from({ length: size }, () => new Array(size).fill(0));
  const isFunc = Array.from({ length: size }, () => new Array(size).fill(false));

  const setFunc = (r, c, val) => {
    if (r >= 0 && r < size && c >= 0 && c < size) {
      modules[r][c] = val ? 1 : 0;
      isFunc[r][c] = true;
    }
  };

  const drawFinder = (top, left) => {
    for (let dr = -1; dr <= 7; dr += 1) {
      for (let dc = -1; dc <= 7; dc += 1) {
        const r = top + dr;
        const c = left + dc;
        if (r < 0 || r >= size || c < 0 || c >= size) continue;
        const inOuter = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
        const onBorder = dr === 0 || dr === 6 || dc === 0 || dc === 6;
        const inCore = dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4;
        setFunc(r, c, inOuter && (onBorder || inCore));
      }
    }
  };

  drawFinder(0, 0);
  drawFinder(0, size - 7);
  drawFinder(size - 7, 0);

  // Patrones de alineación
  if (alignCoords.length >= 2) {
    for (const rCenter of alignCoords) {
      for (const cCenter of alignCoords) {
        if (isFunc[rCenter][cCenter]) continue;
        for (let dr = -2; dr <= 2; dr += 1) {
          for (let dc = -2; dc <= 2; dc += 1) {
            const dark = Math.max(Math.abs(dr), Math.abs(dc)) !== 1;
            setFunc(rCenter + dr, cCenter + dc, dark);
          }
        }
      }
    }
  }

  // Patrones de temporización
  for (let i = 8; i < size - 8; i += 1) {
    setFunc(6, i, i % 2 === 0);
    setFunc(i, 6, i % 2 === 0);
  }

  // Módulo oscuro obligatorio y reserva de bits de formato
  setFunc(size - 8, 8, 1);
  for (let i = 0; i < 9; i += 1) {
    if (!isFunc[8][i]) setFunc(8, i, 0);
    if (!isFunc[i][8]) setFunc(i, 8, 0);
  }
  for (let i = 0; i < 8; i += 1) {
    if (!isFunc[8][size - 1 - i]) setFunc(8, size - 1 - i, 0);
    if (!isFunc[size - 1 - i][8]) setFunc(size - 1 - i, 8, 0);
  }

  // Colocar bits de datos en zigzag
  let bitIdx = 0;
  for (let right = size - 1; right >= 1; right -= 2) {
    if (right === 6) right = 5;
    for (let vert = 0; vert < size; vert += 1) {
      for (let j = 0; j < 2; j += 1) {
        const c = right - j;
        const upward = ((right + 1) & 2) === 0;
        const r = upward ? size - 1 - vert : vert;
        if (!isFunc[r][c] && bitIdx < allBits.length) {
          modules[r][c] = allBits[bitIdx];
          bitIdx += 1;
        }
      }
    }
  }

  // Información de formato para Nivel M (ECC 00) y máscara 0..7
  function computeFormatBits(mask) {
    const data = (0b00 << 3) | mask;
    let rem = data;
    for (let i = 0; i < 10; i += 1) rem = (rem << 1) ^ ((rem >> 9) * 0x537);
    return ((data << 10) | rem) ^ 0x5412;
  }

  function applyMaskAndFormat(mask) {
    const grid = modules.map((row) => row.slice());
    for (let r = 0; r < size; r += 1) {
      for (let c = 0; c < size; c += 1) {
        if (isFunc[r][c]) continue;
        let invert = false;
        if (mask === 0) invert = (r + c) % 2 === 0;
        else if (mask === 1) invert = r % 2 === 0;
        else if (mask === 2) invert = c % 3 === 0;
        else if (mask === 3) invert = (r + c) % 3 === 0;
        else if (mask === 4) invert = (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
        else if (mask === 5) invert = ((r * c) % 2) + ((r * c) % 3) === 0;
        else if (mask === 6) invert = (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
        else invert = (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
        if (invert) grid[r][c] ^= 1;
      }
    }
    const fmt = computeFormatBits(mask);
    for (let i = 0; i < 6; i += 1) grid[8][i] = (fmt >> i) & 1;
    grid[8][7] = (fmt >> 6) & 1;
    grid[8][8] = (fmt >> 7) & 1;
    grid[7][8] = (fmt >> 8) & 1;
    for (let i = 9; i < 15; i += 1) grid[14 - i][8] = (fmt >> i) & 1;
    for (let i = 0; i < 8; i += 1) grid[size - 1 - i][8] = (fmt >> i) & 1;
    for (let i = 8; i < 15; i += 1) grid[8][size - 15 + i] = (fmt >> i) & 1;
    return grid;
  }

  function penaltyScore(grid) {
    let score = 0;
    for (let r = 0; r < size; r += 1) {
      let runLen = 1;
      for (let c = 1; c < size; c += 1) {
        if (grid[r][c] === grid[r][c - 1]) {
          runLen += 1;
          if (runLen === 5) score += 3;
          else if (runLen > 5) score += 1;
        } else {
          runLen = 1;
        }
      }
    }
    for (let c = 0; c < size; c += 1) {
      let runLen = 1;
      for (let r = 1; r < size; r += 1) {
        if (grid[r][c] === grid[r - 1][c]) {
          runLen += 1;
          if (runLen === 5) score += 3;
          else if (runLen > 5) score += 1;
        } else {
          runLen = 1;
        }
      }
    }
    for (let r = 0; r < size - 1; r += 1) {
      for (let c = 0; c < size - 1; c += 1) {
        const sum = grid[r][c] + grid[r + 1][c] + grid[r][c + 1] + grid[r + 1][c + 1];
        if (sum === 0 || sum === 4) score += 3;
      }
    }
    return score;
  }

  let bestGrid = null;
  let bestScore = Infinity;
  for (let m = 0; m < 8; m += 1) {
    const candidate = applyMaskAndFormat(m);
    const score = penaltyScore(candidate);
    if (score < bestScore) {
      bestScore = score;
      bestGrid = candidate;
    }
  }

  const quiet = 2;
  const viewSize = size + quiet * 2;
  const ns = "http://www.w3.org/2000/svg";
  const svg = document.createElementNS(ns, "svg");
  svg.setAttribute("viewBox", `0 0 ${viewSize} ${viewSize}`);
  svg.setAttribute("width", String(sizePx));
  svg.setAttribute("height", String(sizePx));
  svg.setAttribute("role", "img");
  svg.setAttribute("aria-label", `Código QR de acceso: ${text}`);

  const bg = document.createElementNS(ns, "rect");
  bg.setAttribute("width", String(viewSize));
  bg.setAttribute("height", String(viewSize));
  bg.setAttribute("fill", "#ffffff");
  svg.append(bg);

  const paths = [];
  for (let r = 0; r < size; r += 1) {
    for (let c = 0; c < size; c += 1) {
      if (bestGrid[r][c] === 1) {
        paths.push(`M${c + quiet},${r + quiet}h1v1h-1z`);
      }
    }
  }

  const pathEl = document.createElementNS(ns, "path");
  pathEl.setAttribute("d", paths.join(""));
  pathEl.setAttribute("fill", "#111827");
  svg.append(pathEl);

  return svg;
};
