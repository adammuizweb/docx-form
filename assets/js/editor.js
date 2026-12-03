(function () {
  'use strict';

  var root = document.querySelector('[data-dxf-editor]');
  if (!root) return;

  var form = root.querySelector('[data-dxf-editor-form]');
  var list = root.querySelector('[data-dxf-field-list]');
  var empty = root.querySelector('[data-dxf-empty-fields]');
  var jsonInput = root.querySelector('#dxf-descriptor-json');
  var count = root.querySelector('[data-dxf-field-count]');
  var labels = {};
  try { labels = JSON.parse(root.getAttribute('data-dxf-labels') || '{}'); } catch (error) { labels = {}; }

  var typeLabels = {
    text: labels.shortText || 'Short text', email: labels.email || 'Email address', tel: labels.phone || 'Phone number',
    number: labels.number || 'Number', date: labels.date || 'Date', textarea: labels.longText || 'Long text',
    select: labels.dropdown || 'Dropdown', radio: labels.singleChoice || 'Single choice', checkbox: labels.checkbox || 'Checkbox'
  };
  var types = Object.keys(typeLabels);
  var identityLabels = { '': labels.noIdentity || 'No identity binding', name: labels.name || 'Name', email: labels.emailIdentity || 'Email', reference: labels.reference || 'Reference' };
  var descriptor;

  try { descriptor = JSON.parse(jsonInput.value || '{}'); } catch (error) { descriptor = {}; }
  descriptor = normalizeDescriptor(descriptor);

  function normalizeDescriptor(value) {
    value = value && typeof value === 'object' ? value : {};
    var fields = Array.isArray(value.fields) ? value.fields : [];
    return {
      schema: 'docx-form/v1',
      document_filename: String(value.document_filename || 'completed-document.docx'),
      fields: fields.map(normalizeField),
      print: {
        title: String(value.print && value.print.title || 'Completed document'),
        columns: Number(value.print && value.print.columns) === 2 ? 2 : 1,
        show_description: !(value.print && value.print.show_description === false)
      }
    };
  }

  function normalizeField(value, index) {
    value = value && typeof value === 'object' ? value : {};
    var type = types.indexOf(value.type) >= 0 ? value.type : 'text';
    var options = Array.isArray(value.options) ? value.options : [];
    if ((type === 'select' || type === 'radio') && !options.length) options = [{ value: 'option-1', label: 'Option 1' }];
    return {
      key: String(value.key || ('field_' + (index + 1))), label: String(value.label || 'Field ' + (index + 1)), type: type,
      required: value.required === true, max_length: Math.max(1, Number(value.max_length) || (type === 'textarea' ? 5000 : 500)),
      token: String(value.token || '{{' + String(value.key || ('field_' + (index + 1))) + '}}'), help: String(value.help || ''),
      identity: ['name', 'email', 'reference'].indexOf(value.identity) >= 0 && (value.identity !== 'email' || type === 'email') ? value.identity : '',
      options: options.map(function (option, optionIndex) { return { value: String(option && option.value || 'option-' + (optionIndex + 1)), label: String(option && option.label || 'Option ' + (optionIndex + 1)) }; })
    };
  }

  function element(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function labelControl(label, name, value, className) {
    var wrapper = element('label', className || '');
    wrapper.appendChild(element('span', '', label));
    var input = document.createElement('input');
    input.className = 'inp'; input.name = name; input.value = value;
    wrapper.appendChild(input);
    return { wrapper: wrapper, input: input };
  }

  function selectControl(label, name, value, options, className) {
    var wrapper = element('label', className || '');
    wrapper.appendChild(element('span', '', label));
    var select = document.createElement('select'); select.className = 'inp'; select.name = name;
    options.forEach(function (option) {
      var item = element('option', '', option.label); item.value = option.value; item.selected = option.value === value; select.appendChild(item);
    });
    wrapper.appendChild(select);
    return { wrapper: wrapper, input: select };
  }

  function addFieldCard(field, index) {
    var card = element('article', 'dxf-field-card'); card.dataset.index = String(index);
    var head = element('div', 'dxf-field-card-head');
    var title = element('div', 'dxf-field-card-title');
    title.appendChild(element('span', 'dxf-field-number', String(index + 1)));
    var titleText = element('div'); titleText.appendChild(element('strong', '', field.label || ('Field ' + (index + 1)))); titleText.appendChild(element('small', '', '{{' + field.key + '}}'));
    title.appendChild(titleText); head.appendChild(title);
    var actions = element('div', 'dxf-field-actions');
    [['↑', 'up', labels.moveUp || 'Move up'], ['↓', 'down', labels.moveDown || 'Move down'], ['×', 'remove', labels.removeField || 'Remove field']].forEach(function (item) {
      var button = element('button', item[1] === 'remove' ? 'dxf-icon-btn dxf-remove-field' : 'dxf-icon-btn', item[0]); button.type = 'button'; button.title = item[2]; button.setAttribute('aria-label', item[2]); button.dataset.action = item[1]; actions.appendChild(button);
    });
    head.appendChild(actions); card.appendChild(head);

    var grid = element('div', 'dxf-field-card-grid');
    var label = labelControl(labels.fieldLabel || 'Field label', 'field-label', field.label, 'dxf-field-label');
    var key = labelControl(labels.fieldKey || 'Field key', 'field-key', field.key, '');
    var type = selectControl(labels.fieldType || 'Field type', 'field-type', field.type, types.map(function (typeName) { return { value: typeName, label: typeLabels[typeName] }; }), '');
    var identity = selectControl(labels.identityBinding || 'Identity binding', 'field-identity', field.identity, Object.keys(identityLabels).map(function (keyName) { return { value: keyName, label: identityLabels[keyName] }; }), '');
    var max = labelControl(labels.maximumLength || 'Maximum length', 'field-max-length', String(field.max_length), ''); max.input.type = 'number'; max.input.min = '1'; max.input.max = field.type === 'textarea' ? '10000' : (field.type === 'checkbox' ? '1' : '1000');
    [label, key, type, identity, max].forEach(function (control) { grid.appendChild(control.wrapper); });
    var help = labelControl(labels.helpText || 'Help text', 'field-help', field.help, 'dxf-wide-label'); help.input.tagName === 'TEXTAREA';
    var helpInput = document.createElement('textarea'); helpInput.className = 'inp'; helpInput.name = 'field-help'; helpInput.value = field.help; help.wrapper.replaceChild(helpInput, help.input); grid.appendChild(help.wrapper);
    var required = element('label', 'dxf-check-label'); var requiredInput = document.createElement('input'); requiredInput.type = 'checkbox'; requiredInput.name = 'field-required'; requiredInput.checked = field.required; var requiredText = element('span'); requiredText.appendChild(element('strong', '', labels.required || 'Required')); requiredText.appendChild(element('small', '', labels.requiredHelp || 'The user must complete this field.')); required.appendChild(requiredInput); required.appendChild(requiredText); grid.appendChild(required);
    card.appendChild(grid);

    var optionBox = element('div', 'dxf-field-options'); optionBox.dataset.options = 'true';
    if (field.type === 'select' || field.type === 'radio') {
      optionBox.appendChild(element('strong', '', labels.answerOptions || 'Answer options'));
      var optionList = element('div', 'dxf-option-list');
      (field.options.length ? field.options : [{ value: 'option-1', label: 'Option 1' }]).forEach(function (option) { optionList.appendChild(optionRow(option)); });
      optionBox.appendChild(optionList);
      var addOption = element('button', 'dxf-secondary-btn dxf-add-option', labels.addOption || 'Add option'); addOption.type = 'button'; optionBox.appendChild(addOption);
    }
    card.appendChild(optionBox);
    [label.input, key.input, type.input, identity.input, max.input, helpInput, requiredInput].forEach(function (input) { input.addEventListener('input', sync); input.addEventListener('change', sync); });
    type.input.addEventListener('change', renderFields);
    key.input.addEventListener('blur', function () { key.input.value = slugKey(key.input.value, index); sync(); });
    actions.addEventListener('click', function (event) { var button = event.target.closest('button'); if (!button) return; var position = Number(card.dataset.index); if (button.dataset.action === 'remove') descriptor.fields.splice(position, 1); if (button.dataset.action === 'up' && position > 0) swap(position, position - 1); if (button.dataset.action === 'down' && position < descriptor.fields.length - 1) swap(position, position + 1); renderFields(); });
    var addOptionButton = optionBox.querySelector('.dxf-add-option'); if (addOptionButton) addOptionButton.addEventListener('click', function () { var row = optionRow({ value: 'option-' + (optionBox.querySelectorAll('.dxf-option-row').length + 1), label: 'Option ' + (optionBox.querySelectorAll('.dxf-option-row').length + 1) }); optionBox.querySelector('.dxf-option-list').appendChild(row); sync(); });
    list.appendChild(card);
  }

  function optionRow(option) {
    var row = element('div', 'dxf-option-row'); var value = labelControl(labels.storedValue || 'Stored value', 'option-value', option.value, ''); var label = labelControl(labels.displayedLabel || 'Displayed label', 'option-label', option.label, '');
    row.appendChild(value.wrapper); row.appendChild(label.wrapper); var remove = element('button', 'dxf-icon-btn dxf-remove-option', '×'); remove.type = 'button'; remove.title = labels.removeOption || 'Remove option'; remove.addEventListener('click', function () { row.remove(); sync(); }); row.appendChild(remove);
    [value.input, label.input].forEach(function (input) { input.addEventListener('input', sync); }); return row;
  }

  function slugKey(value, index) { var result = String(value || '').toLowerCase().replace(/[^a-z0-9_.]+/g, '_').replace(/_+/g, '_').replace(/^[^a-z]+/, ''); return result || 'field_' + (index + 1); }
  function swap(a, b) { var item = descriptor.fields[a]; descriptor.fields[a] = descriptor.fields[b]; descriptor.fields[b] = item; }

  function readFields() {
    return Array.prototype.map.call(list.querySelectorAll('.dxf-field-card'), function (card, index) {
      var input = function (name) { return card.querySelector('[name="' + name + '"]'); };
      var type = input('field-type').value; var maximum = type === 'textarea' ? 10000 : (type === 'checkbox' ? 1 : 1000);
      var field = { key: slugKey(input('field-key').value, index), label: input('field-label').value.trim(), type: type, required: input('field-required').checked, max_length: Math.min(maximum, Math.max(1, Number(input('field-max-length').value) || 1)), token: '', help: input('field-help').value, identity: input('field-identity').value };
      field.token = '{{' + field.key + '}}'; if (!field.identity) delete field.identity;
      if (field.identity === 'email' && field.type !== 'email') delete field.identity;
      if (field.type === 'select' || field.type === 'radio') field.options = Array.prototype.map.call(card.querySelectorAll('.dxf-option-row'), function (row) { return { value: row.querySelector('[name="option-value"]').value.trim(), label: row.querySelector('[name="option-label"]').value.trim() }; });
      return field;
    });
  }

  function sync() {
    descriptor.fields = readFields();
    descriptor.document_filename = root.querySelector('[data-dxf-root="document_filename"]').value;
    descriptor.print.title = root.querySelector('[data-dxf-print="title"]').value;
    descriptor.print.columns = Number(root.querySelector('[data-dxf-print="columns"]').value) === 2 ? 2 : 1;
    descriptor.print.show_description = root.querySelector('[data-dxf-print="show_description"]').checked;
    jsonInput.value = JSON.stringify(descriptor, null, 2);
  }

  function renderFields() {
    list.textContent = ''; descriptor.fields.forEach(addFieldCard); empty.hidden = descriptor.fields.length > 0; count.textContent = descriptor.fields.length + ' ' + (labels.fields || 'fields'); sync();
  }

  root.querySelector('[data-dxf-add-field]').addEventListener('click', function () { var index = descriptor.fields.length; descriptor.fields.push(normalizeField({ key: 'field_' + (index + 1), label: labels.newField || 'New field', type: 'text' }, index)); renderFields(); var cards = list.querySelectorAll('.dxf-field-card'); if (cards[index]) cards[index].scrollIntoView({ behavior: 'smooth', block: 'center' }); });
  root.querySelectorAll('[data-dxf-root], [data-dxf-print]').forEach(function (input) { input.addEventListener('input', sync); input.addEventListener('change', sync); });
  form.addEventListener('submit', sync);
  renderFields();
}());
