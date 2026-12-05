/*global dotclear */
'use strict';

/**
 * Add a password strength meter under every input type password with `pw-strength` class
 *
 * @param      {{min: string, avg: string, max: string}}  opts    The options
 *
 * @param       opts.min  Label used to indicate low quality password (default = '-')
 * @param       opts.avg  Label used to indicate average quality password (default = '~')
 * @param       opts.max  Label used to indicate high quality password (default = '+')
 */
dotclear.passwordStrength = (opts) => {
  const options = {
    min: '-',
    avg: '~',
    max: '+',
    ...opts,
  };

  /**
   * Calculates the entropy (inspired by: https://github.com/autonomoussoftware/fast-password-entropy).
   *
   * @param      {Element}   input   Input password field
   * @return     {number}            The entropy (from 0 to 99).
   */
  const computeEntropy = (input) => {
    const value = input.value ?? '';
    if (!value) return 0;

    // Nombre de points de code Unicode (évite de doubler les caractères hors BMP)
    const length = [...value].length;

    const charsets = [
      { re: /\p{Ll}/u, length: 26 }, // Minuscules (latin, cyrillique, grec, etc.)
      { re: /\p{Lu}/u, length: 26 }, // Majuscules
      { re: /\p{Lo}/u, length: 50 }, // Lettres sans casse (arabe, CJK, etc.)
      { re: /\p{Nd}/u, length: 10 }, // Chiffres décimaux
      { re: /[^\p{L}\p{N}]/u, length: 33 }, // Symboles et ponctuation
    ];

    const charsetSize = charsets.reduce((total, cs) => total + (cs.re.test(value) ? cs.length : 0), 0);

    if (charsetSize <= 1) return 0;

    const entropy = Math.round((length * Math.log(charsetSize)) / Math.LN2);
    return Math.max(0, Math.min(entropy, 99));
  };

  // Update meter
  const updateMeter = (event) => {
    const password = event.currentTarget;

    // Find associated meter
    let meter = password.nextElementSibling;
    while (meter && !meter.matches('.pw-strength-meter')) {
      meter = meter.nextElementSibling;
    }
    if (!meter) return;

    // Get current strength
    const meterValue = computeEntropy(password);

    const low = Number(meter.getAttribute('low') ?? 30);
    const high = Number(meter.getAttribute('high') ?? 60);

    let meterContent = options.avg;
    if (meterValue >= high) {
      meterContent = options.max;
    } else if (meterValue <= low) {
      meterContent = options.min;
    }

    // Update meter
    meter.setAttribute('value', String(meterValue));
    meter.setAttribute('title', meterContent);
    meter.textContent = meterContent;
  };

  // Compose meter
  const meterTemplate = new DOMParser().parseFromString(
    '<meter aria-live="polite" class="pw-strength-meter" value="0" title="" min="0" max="99" optimum="99" low="30" high="60"></meter>',
    'text/html',
  ).body.firstElementChild;

  // Add a meter to each password.pw-strength
  const passwordFields = document.querySelectorAll('input[type="password"].pw-strength');
  for (const passwordField of passwordFields) {
    const meter = meterTemplate.cloneNode(true);
    const sibling = passwordField.nextElementSibling;

    if (sibling?.classList.contains('pw-show') || sibling?.classList.contains('pw-hide')) {
      sibling.after(meter);
    } else {
      passwordField.after(meter);
    }

    // Adjust meter size (displayed below password field)
    meter.style.inlineSize = globalThis.getComputedStyle(passwordField).getPropertyValue('width');
    passwordField.addEventListener('input', updateMeter);
  }
};
