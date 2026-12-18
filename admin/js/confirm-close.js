/*global dotclear */
'use strict';

dotclear.confirmClose = class {
  // Message par défaut et configuration interne
  prompt = 'You have unsaved changes.';
  forms_id = [];
  forms_patterns = []; // Liste de patterns (ID exact, joker '*' ou RegExp)
  forms_regex = []; // Version compilée des patterns en RegExp
  forms_snapshots = new Map();
  form_submit = false;
  dirty_class = 'dirty'; // Classe CSS permettant de forcer un formulaire comme modifié ("dirty")
  ignore_class = 'no-monitor'; // Classe CSS excluant un formulaire de la surveillance
  submitted_forms = new WeakSet(); // Garde la trace des formulaires auxquels l'écouteur 'submit' est déjà attaché

  constructor(...args) {
    // Récupère les IDs exacts ou patterns passés en arguments (si vide, tous les <form> seront suivis)
    if (args.length > 0) {
      for (const argument of args) {
        this.addIdPattern(argument);
      }
    }
  }

  /**
   * Convertit un pattern d'ID (RegExp, chaîne avec joker '*' ou ID exact) en RegExp ancrée.
   * @param {string|RegExp} pattern
   * @returns {RegExp|null}
   */
  compileIdPattern(pattern) {
    if (pattern instanceof RegExp) {
      return pattern;
    }
    if (typeof pattern !== 'string' || pattern === '') {
      return null;
    }
    const escaped = pattern.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\\\*/g, '.*');
    return new RegExp(`^${escaped}$`);
  }

  /**
   * Ajoute un ID exact ou un pattern d'ID à la liste des critères de sélection.
   * @param {string|RegExp} pattern
   */
  addIdPattern(pattern) {
    const regex = this.compileIdPattern(pattern);
    if (!regex) {
      return;
    }
    this.forms_patterns.push(pattern);
    this.forms_regex.push(regex);
    if (typeof pattern === 'string' && !pattern.includes('*')) {
      this.forms_id.push(pattern);
    }
  }

  /**
   * Indique si un formulaire correspond aux patterns d'ID configurés.
   * @param {HTMLFormElement} form
   * @returns {boolean}
   */
  matchesFormId(form) {
    if (this.forms_regex.length === 0) {
      return true;
    }
    const id = typeof form?.id === 'string' ? form.id : form?.getAttribute?.('id');
    const name = typeof form?.name === 'string' ? form.name : form?.getAttribute?.('name');
    const ref = id || name;
    if (!ref || typeof ref !== 'string') {
      return false;
    }
    return this.forms_regex.some((regex) => regex.test(ref));
  }

  /**
   * Indique si un formulaire doit être exclu de la surveillance.
   * @param {HTMLFormElement} form
   * @returns {boolean}
   */
  isExcludedForm(form) {
    return Boolean(this.ignore_class && form?.classList?.contains(this.ignore_class));
  }

  /**
   * Identifie un formulaire de manière stable dans la Map (par son id si présent, sinon par son name si présent, sinon par sa référence DOM).
   * @param {HTMLFormElement} form
   * @returns {string|HTMLFormElement}
   */
  getFormKey(form) {
    const id = typeof form?.id === 'string' ? form.id : form?.getAttribute?.('id');
    if (id) {
      return id;
    }
    const name = typeof form?.name === 'string' ? form.name : form?.getAttribute?.('name');
    if (name) {
      return name;
    }
    return form;
    }

  /**
   * Compare deux valeurs de snapshot (scalaires ou tableaux sans tenir compte de l'ordre).
   * @param {*} currentVal
   * @param {*} sourceVal
   * @returns {boolean}
   */
  valuesEqual(currentVal, sourceVal) {
    if (Array.isArray(currentVal) || Array.isArray(sourceVal)) {
      if (!Array.isArray(currentVal) || !Array.isArray(sourceVal)) {
        return false;
      }
      if (currentVal.length !== sourceVal.length) {
        return false;
      }
      const normalize = (val) => (val === null || val === undefined ? '' : String(val));
      const sortedCurrent = [...currentVal].map(normalize).sort();
      const sortedSource = [...sourceVal].map(normalize).sort();
      return sortedCurrent.every((item, idx) => item === sortedSource[idx]);
    }
    return sourceVal === currentVal;
  }

  /**
   * Construit l'objet de référence (valeurs des champs + contenu des iframes) pour un formulaire donné.
   * Regroupe les champs partageant le même `name` (ex. `filters_active[]`) dans un tableau.
   * @param {HTMLFormElement} form
   * @returns {Object}
   */
  getFormSnapshot(form) {
    const snapshot = {};

    // Parcourt tous les contrôles du formulaire (inputs, selects, textareas, etc.)
    if (form?.elements) {
      const nameCounts = new Map();
      for (let i = 0; i < form.elements.length; i++) {
        const element = form[i];
        if (element.name) {
          nameCounts.set(element.name, (nameCounts.get(element.name) ?? 0) + 1);
        }
      }

      for (let i = 0; i < form.elements.length; i++) {
        const element = form[i];
        const value = this.getFormElementValue(element);
        if (value === undefined) {
          continue;
        }

        const hasId = element.id !== undefined && element.id !== '';
        const isMultiName = element.name && (nameCounts.get(element.name) ?? 0) > 1;

        if (isMultiName) {
          const key = element.name;
          if (!Array.isArray(snapshot[key])) {
            snapshot[key] = [];
          }
          snapshot[key].push(value);
        } else {
          const key = hasId ? element.id : element.name;
          snapshot[key] = value;
        }
      }
    }

    // Parcourt les iframes imbriquées dans le formulaire (ex. éditeurs riches)
    const iframes = form.getElementsByTagName('iframe');
    if (iframes !== undefined) {
      for (const iframe of iframes) {
        const body = iframe.contentDocument?.body;
        if (body?.id !== undefined && body.id !== '') {
          snapshot[body.id] = body.innerHTML;
        }
      }
    }

    return snapshot;
  }

  /**
   * Enregistre l'état initial de tous les formulaires surveillés dans `this.forms_snapshots`.
   */
  getCurrentForms() {
    const formsInPage = this.getForms();
    this.forms_snapshots = new Map();

    for (const form of formsInPage) {
      this.forms_snapshots.set(this.getFormKey(form), this.getFormSnapshot(form));

      // Attache l'écouteur de soumission une seule fois par formulaire
      if (!this.submitted_forms.has(form)) {
        this.submitted_forms.add(form);
        form.addEventListener('submit', () => {
          this.form_submit = true;
        });
      }
    }
  }

  /**
   * Réinitialise l'état de référence d'un formulaire précis (ou de tous si formId est omis),
   * sans écraser les snapshots des autres formulaires.
   * @param {string|null} formId - ID du formulaire à réinitialiser, ou null pour tous les formulaires surveillés.
   */
  resetForms(formId = null) {
    if (!(this.forms_snapshots instanceof Map)) {
      this.forms_snapshots = new Map();
    }

    const targetForms = formId
      ? [document.getElementById(formId)].filter((form) => form && !this.isExcludedForm(form))
      : this.getForms();

    for (const form of targetForms) {
      // Retire le marquage manuel "dirty" uniquement sur ce formulaire
      if (this.dirty_class) {
        form.classList?.remove(this.dirty_class);
      }

      // Met à jour uniquement l'entrée de ce formulaire dans la Map
      this.forms_snapshots.set(this.getFormKey(form), this.getFormSnapshot(form));
    }

    this.form_submit = false;
  }

  /**
   * Compare l'état actuel des formulaires avec l'état initial enregistré dans `this.forms_snapshots`.
   * @returns {boolean} false si au moins un formulaire est modifié ("dirty"), true sinon.
   */
  compareForms() {
    if (!(this.forms_snapshots instanceof Map) || this.forms_snapshots.size === 0) {
      return true;
    }

    // Vérifie que chaque clé de `current` a la même valeur dans `source` (si la clé existe dans `source`)
    const formMatch = (current, source) =>
      Object.keys(current).every(
        (key) => !Object.hasOwn(source, key) || this.valuesEqual(current[key], source[key]),
      );

    const formsInPage = this.getForms();

    for (const form of formsInPage) {
      if (this.isExcludedForm(form)) {
        continue;
      }

      const key = this.getFormKey(form);
      const sourceSnapshot = this.forms_snapshots.get(key);

      // Si ce formulaire n'a pas encore de snapshot enregistré, on ne le bloque pas
      if (!sourceSnapshot) {
        continue;
      }

      // 1. Marqueur manuel via classe CSS sur l'élément <form>
      if (this.dirty_class && form.classList?.contains(this.dirty_class)) {
        return false;
      }

      // 2. Détection spécifique CodeMirror : classe "cm_dirty" sur un textarea
      if (form?.elements) {
        for (let i = 0; i < form.elements.length; i++) {
          const element = form[i];
          if (element.type === 'textarea' && element.classList.contains('cm_dirty')) {
            return false;
          }
        }
      }

      // 3. Compare le snapshot courant avec le snapshot de référence de ce formulaire
      const currentSnapshot = this.getFormSnapshot(form);
      if (!formMatch(currentSnapshot, sourceSnapshot)) {
        return false;
      }
    }

    return true;
  }

  /**
   * Retourne la liste des éléments <form> à surveiller (filtrés par patterns et hors `ignore_class`).
   */
  getForms() {
    if (!document.getElementsByTagName || !document.getElementById) {
      return [];
    }

    const forms = Array.from(document.getElementsByTagName('form')).filter(
      (form) => !this.isExcludedForm(form),
    );

    if (this.forms_regex.length > 0) {
      return forms.filter((form) => this.matchesFormId(form));
    }

    return forms;
  }

  /**
   * Extrait la valeur à comparer pour un élément de formulaire, ou `undefined` s'il doit être ignoré.
   */
  getFormElementValue(e) {
    if (
      // Élément inexistant
      e === undefined ||
      // Élément sans id ni name
      ((e.id === undefined || e.id === '') && (e.name === undefined || e.name === '')) ||
      // Boutons simples et boutons de soumission
      (e.type !== undefined && (e.type === 'button' || e.type === 'submit')) ||
      // Champs en lecture seule
      e.hasAttribute('readonly') ||
      // Éléments utilitaires propres à l'interface Dotclear
      e.classList.contains('meta-helper') ||
      e.classList.contains('checkbox-helper')
    ) {
      return undefined;
    }

    // Cases à cocher et boutons radio : valeur si coché, sinon null
    if (e.type !== undefined && (e.type === 'radio' || e.type === 'checkbox')) {
      return e.checked ? e.value : null;
    }

    // Les champs mot de passe sont neutralisés (null) sauf s'il s'agit des champs de changement de mot de passe
    if (e.type !== undefined && e.type === 'password' && e.autocomplete !== 'new-password') {
      return null;
    }

    return e.value === undefined ? null : e.value;
  }

  /**
   * Check if an alert should be fired.
   * @returns {boolean}
   */
  hasUnsavedChanges() {
    return !this.form_submit && !this.compareForms();
  }
};

globalThis.addEventListener('load', () => {
  const confirm_close = dotclear.getData('confirm_close');
  const formSelectors =
    Array.isArray(confirm_close.patterns) && confirm_close.patterns.length > 0
      ? confirm_close.patterns
      : Array.isArray(confirm_close.forms)
        ? confirm_close.forms
        : [];

  dotclear.confirmClosePage = new dotclear.confirmClose(...formSelectors);
  dotclear.confirmClosePage.prompt = confirm_close.prompt;
  dotclear.confirmClosePage.lowbattery = confirm_close.lowbattery;
  if (confirm_close.dirty_class) {
    dotclear.confirmClosePage.dirty_class = confirm_close.dirty_class;
  }
  if (confirm_close.ignore_class) {
    dotclear.confirmClosePage.ignore_class = confirm_close.ignore_class;
  }

  // Wait one second to let CKEditor loading its instances if any
  setTimeout(() => dotclear.confirmClosePage.getCurrentForms(), 1000);

  if (navigator.getBattery) {
    const checkBattery = () => {
      navigator.getBattery().then((battery) => {
        const level = battery.level * 100;
        if (level < 5 && dotclear.confirmClosePage?.hasUnsavedChanges()) {
          // Form unsaved, emit a warning
          const message = dotclear.confirmClosePage.lowbattery.replace(/%d/, level);
          alert(message);
        }
      });
    };

    // Add monitor to detect low battery every 5 minutes
    dotclear.confirmClosePage.monitor = setInterval(checkBattery, 5 * 60 * 1000);
  }

  const checkDirty = () => {
    // Add/remove .dirty class/data attribute to document if at least one of monitored forms is dirty
    const target = document.documentElement;
    if (dotclear.confirmClosePage?.hasUnsavedChanges()) {
      target.classList.add('dirty');
      target.dataset.dirty = '1';
    } else {
      target.classList.remove('dirty');
      target.dataset.dirty = '';
    }
  };

  // Add monitor to detect dirty forms every 500 ms (check last about 1ms to 10ms)
  dotclear.confirmClosePage.dirty = setInterval(checkDirty, 500);
});

globalThis.addEventListener('beforeunload', (event) => {
  if (!dotclear.confirmClosePage?.hasUnsavedChanges()) {
    return;
  }
  if (dotclear.debug) {
    console.log('Confirmation before exiting is required.');
  }
  event.preventDefault(); // HTML5 specification
});
