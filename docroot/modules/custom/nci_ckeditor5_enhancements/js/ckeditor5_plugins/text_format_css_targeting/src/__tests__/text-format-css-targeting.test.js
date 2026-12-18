import plugins from '../index';

jest.mock('ckeditor5/src/core', () => ({
  Plugin: class {
    constructor(editor) {
      this.editor = editor;
    }
  },
}));

function initializePlugin(settings, element = document.createElement('div')) {
  const root = {};
  const writer = { addClass: jest.fn() };
  const view = {
    document: { getRoot: () => root },
    change: jest.fn(callback => callback(writer)),
  };
  const events = new EventTarget();
  const editor = {
    on: events.addEventListener.bind(events),
    config: { get: key => settings[key] },
    ui: { element },
    editing: { view },
  };
  new plugins.TextFormatCSSTargeting(editor).init();
  return { element, view, writer, root, ready: () => events.dispatchEvent(new Event('ready')) };
}

test('sets the format on the editor UI and adds classes to the editing root when ready', () => {
  const classes = ['ck-content--legacy', 'custom-preview'];
  const { element, view, writer, root, ready } = initializePlugin({
    text_format_css_targeting: { format: 'full_html', css_classes: classes },
  });

  expect(element.hasAttribute('data-text-format')).toBe(false);
  expect(view.change).not.toHaveBeenCalled();
  ready();
  expect(element.getAttribute('data-text-format')).toBe('full_html');
  expect(writer.addClass).toHaveBeenCalledWith(classes, root);
});

test('adds editing classes even when the editor has no UI element', () => {
  const { writer, root, ready } = initializePlugin({
    text_format_css_targeting: { format: 'full_html', css_classes: ['custom-preview'] },
  }, null);

  ready();
  expect(writer.addClass).toHaveBeenCalledWith(['custom-preview'], root);
});

test('leaves the editor untouched when Drupal supplies no settings', () => {
  const { element, view, ready } = initializePlugin({});
  ready();
  expect(element.hasAttribute('data-text-format')).toBe(false);
  expect(view.change).not.toHaveBeenCalled();
});

test.each([[], 'custom-preview'])('sets the format without applying an empty or invalid class list (%j)', cssClasses => {
  const { element, view, ready } = initializePlugin({
    text_format_css_targeting: { format: 'basic_html', css_classes: cssClasses },
  });
  ready();
  expect(element.getAttribute('data-text-format')).toBe('basic_html');
  expect(view.change).not.toHaveBeenCalled();
});
