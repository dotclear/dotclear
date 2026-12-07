/*global dotclear, jQuery */
'use strict';

dotclear.MetaEditor = class {
  constructor(target, meta_field, meta_type, meta_options = {}) {
    this.meta_url = meta_options.meta_url || '';
    this.text_confirm_remove = meta_options.text_confirm_remove || 'Are you sure you want to remove this %s?';
    this.text_add_meta = meta_options.text_add_meta || 'Add a %s to this entry';
    this.text_choose = meta_options.text_choose || 'Choose from list';
    this.text_all = meta_options.text_all || 'all';
    this.text_separation = meta_options.text_separation || 'Separate each %s by comas';
    this.list_type = meta_options.list_type || 'more';

    this.target = target;
    this.target_node = target instanceof jQuery ? target.get(0) : target;

    this.meta_type = meta_type;
    this.meta_dialog = null;
    this.meta_list = undefined;

    this.meta_field = meta_field;
    this.meta_field_node = meta_field instanceof jQuery ? meta_field.get(0) : meta_field;

    this.submit_button = null;
    this.post_id = false;
    this.service_uri = dotclear.servicesUri;
  }

  #formatText(template) {
    return template.replaceAll('%s', this.meta_type);
  }

  #createRemoveButton(metaId) {
    const button = dotclear.htmlToNode(
      '<button type="button" class="metaRemove meta-helper"><img src="images/trash.svg" alt="remove"></button>',
    );
    button.dataset.metaId = metaId;
    button.addEventListener('click', (event) => {
      event.preventDefault();
      this.removeMeta(event.currentTarget.dataset.metaId);
    });
    return button;
  }

  #renderMetaItems(items) {
    this.meta_list.replaceChildren();

    for (const item of items) {
      const metaId = typeof item === 'string' ? item : item.meta_id;
      const uri = typeof item === 'string' ? null : item.uri;

      const li = document.createElement('li');
      li.prepend(this.#createRemoveButton(metaId));

      if (uri !== null) {
        const link = document.createElement('a');
        link.href = `${this.meta_url}${uri}`;
        link.textContent = metaId;
        li.append(link);
      } else {
        li.append(document.createTextNode(metaId));
      }

      this.meta_list.append(li);
    }
  }

  displayMeta(type, post_id, input_id = 'post_meta_input') {
    this.meta_type = type;
    this.post_id = post_id;
    this.meta_list = undefined;
    this.target_node.replaceChildren();

    this.meta_dialog = document.createElement('input');
    this.meta_dialog.type = 'text';
    this.meta_dialog.className = 'ib meta-helper';
    this.meta_dialog.title = this.#formatText(this.text_add_meta);
    this.meta_dialog.id = input_id;

    let selectingFromAutocomplete = false;

    this.meta_dialog.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        // Avoid form submission when pressing Enter
        event.preventDefault();
        event.stopPropagation();

        // Keep selection only when confirming an autocomplete suggestion: JQuery.autocomplete() classes
        selectingFromAutocomplete = Boolean(document.querySelector('.ac_results .ac_over'));
      }
    });

    this.meta_dialog.addEventListener('keyup', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        event.stopPropagation();

        if (selectingFromAutocomplete) {
          selectingFromAutocomplete = false;
          return;
        }

        this.addMeta(event.currentTarget.value);
      }
    });

    this.submit_button = dotclear.htmlToNode('<input type="button" value="ok" class="ib meta-helper">');
    this.submit_button.addEventListener('click', (event) => {
      event.preventDefault();
      this.addMeta(this.meta_dialog.value);
    });

    this.addMetaDialog();

    if (!this.post_id && this.meta_field_node) {
      this.target_node.append(this.meta_field_node);
    }

    this.displayMetaList();
  }

  displayMetaList() {
    if (!this.meta_list) {
      this.meta_list = dotclear.htmlToNode('<ul class="metaList"></ul>');
      this.target_node.prepend(this.meta_list);
    }

    if (!this.post_id) {
      const meta = this.splitMetaValues(this.meta_field_node?.value || '');
      this.#renderMetaItems(meta);
      return;
    }

    dotclear.jsonServicesGet(
      'getMeta',
      (data) => {
        this.#renderMetaItems(data);
      },
      {
        metaType: this.meta_type,
        sortby: 'metaId,asc',
        postId: this.post_id,
      },
    );
  }

  addMetaDialog() {
    this.meta_dialog = this.meta_dialog instanceof jQuery ? this.meta_dialog.get(0) : this.meta_dialog;

    const inputPara = document.createElement('p');
    inputPara.append(this.meta_dialog);
    if (this.submit_button !== null) {
      inputPara.append(' ', this.submit_button);
    }
    this.target_node.append(inputPara);

    if (this.text_separation !== '') {
      const notePara = document.createElement('p');
      notePara.classList.add('form-note');
      notePara.textContent = this.#formatText(this.text_separation);
      this.target_node.append(notePara);
    }

    this.showMetaList(this.list_type, this.target_node);
  }

  showMetaList(list_type, targetNode) {
    const params = { metaType: this.meta_type, sortby: 'metaId,asc' };
    if (list_type === 'more') {
      params.limit = 30;
    }

    dotclear.jsonServicesGet(
      'getMeta',
      (data) => {
        for (const element of targetNode.querySelectorAll('.addMeta')) {
          element.remove();
        }

        if (!Array.isArray(data) || data.length === 0) {
          return;
        }

        const pl = document.createElement('p');
        pl.className = 'addMeta';

        data.forEach((elt, index) => {
          const metaButton = document.createElement('button');
          metaButton.type = 'button';
          metaButton.className = 'metaItem meta-helper';
          metaButton.textContent = elt.meta_id;
          metaButton.addEventListener('click', (event) => {
            event.preventDefault();
            const merged = this.splitMetaValues(`${this.meta_dialog.value},${elt.meta_id}`);
            this.meta_dialog.value = merged.join(',');
          });

          if (index > 0) {
            pl.append(', ');
          }
          pl.append(metaButton);
        });

        if (list_type === 'more') {
          const moreButton = document.createElement('button');
          moreButton.type = 'button';
          moreButton.className = 'button metaGetMore meta-helper';
          moreButton.append(this.text_all + String.fromCodePoint(160, 187));
          moreButton.addEventListener('click', (event) => {
            event.preventDefault();
            this.showMetaList('more-all', targetNode);
          });
          pl.append(' ... ', moreButton);
        }

        if (list_type !== 'more-all') {
          pl.classList.add('hide');

          const actionPara = document.createElement('p');
          const chooseButton = document.createElement('button');
          chooseButton.type = 'button';
          chooseButton.className = 'button metaGetList meta-helper';
          chooseButton.textContent = this.text_choose;
          chooseButton.addEventListener('click', (event) => {
            event.preventDefault();
            pl.classList.remove('hide');
            event.currentTarget.remove();
          });

          actionPara.append(chooseButton);
          targetNode.append(actionPara);
        }

        targetNode.append(pl);
      },
      params,
    );
  }

  addMeta(str) {
    const incoming = this.splitMetaValues(str).join(',');

    if (!this.post_id) {
      const merged = this.splitMetaValues(`${this.meta_field_node.value},${incoming}`);
      this.meta_field_node.value = merged.join(',');
      this.meta_dialog.value = '';
      this.displayMetaList();
      return;
    }

    dotclear.jsonServicesPost(
      'setPostMeta',
      (_data) => {
        this.meta_dialog.value = '';
        this.displayMetaList();
      },
      {
        postId: this.post_id,
        metaType: this.meta_type,
        meta: incoming,
      },
    );
  }

  removeMeta(meta_id) {
    if (!this.post_id) {
      const meta = this.splitMetaValues(this.meta_field_node.value);
      const filtered = meta.filter((item) => item !== meta_id);
      this.meta_field_node.value = filtered.join(',');
      this.displayMetaList();
      return;
    }

    const confirmMsg = this.#formatText(this.text_confirm_remove);
    if (globalThis.confirm(confirmMsg)) {
      dotclear.jsonServicesPost(
        'delMeta',
        (_data) => {
          this.displayMetaList();
        },
        {
          postId: this.post_id,
          metaId: meta_id,
          metaType: this.meta_type,
        },
      );
    }
  }

  splitMetaValues(str) {
    const uniqueValues = new Set(
      str
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean),
    );
    return Array.from(uniqueValues).sort((a, b) => a.localeCompare(b));
  }
};

if (!dotclear.modern) {
  // Dotclear Legacy (may be deleted in future)

  // biome-ignore lint/correctness/noInnerDeclarations: <legacy code>
  // biome-ignore lint/correctness/noUnusedVariables: <legacy code>
  var metaEditor = dotclear.MetaEditor;
}
