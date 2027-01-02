/**
 * @license AGPL-3.0
 * @package elabftw
 */
import type { Editor } from 'tinymce/tinymce';
import { inTexFormula, isTexTrigger, texInsertion, texLabel, texSuggestions } from './texCompletion';

const ignored = 'pre, code, .mathjax-ignore';

export function enableTinyTexCompletion(editor: Editor): void {
  // TinyMCE debounces lookups, but Enter immediately accepts the highlighted item.
  // Refresh only an active TeX menu so a completed command gets normal Enter handling.
  let active = false;
  editor.on('AutocompleterEnd', () => { active = false; });
  editor.on('input', () => {
    if (active) editor.execCommand('mceAutocompleterReload');
  });

  editor.ui.registry.addAutocompleter('tex', {
    trigger: '\\',
    minChars: 1,
    columns: 1,
    matches: (range, _text, pattern) => {
      if (editor.composing || !editor.selection.isCollapsed() || !texSuggestions(pattern).length) return false;
      if (editor.dom.getParent(range.startContainer, ignored)) return false;

      // Include surrounding inline formatting, but never inherit math from another paragraph or cell.
      const block = editor.dom.getParent(range.startContainer, editor.dom.isBlock);
      if (!block) return false;
      const prefix = range.cloneRange();
      prefix.selectNodeContents(block);
      prefix.setEnd(range.startContainer, range.startOffset);
      // Math cannot span ignored content. Keep ordinary inline formatting in the range.
      editor.dom.select(ignored, block).forEach(element => {
        if (prefix.intersectsNode(element)) prefix.setStartAfter(element);
      });
      const before = prefix.toString();
      return isTexTrigger(before) && inTexFormula(before, 'html');
    },
    fetch: async pattern => {
      active = true;
      return texSuggestions(pattern).map(command => ({
        type: 'autocompleteitem',
        value: command,
        text: texLabel(command),
      }));
    },
    onAction: (api, range, command) => {
      api.hide();
      if (!('\\' + command).startsWith(range.toString())) return;
      editor.undoManager.transact(() => {
        // TinyMCE includes the trigger in the range. Keep environments in one paragraph.
        const { text, caret } = texInsertion(command.replaceAll('\n', ''));
        // A trailing ordinary space collapses at the end of a contenteditable paragraph.
        const node = editor.getDoc().createTextNode('\\' + text.replace(/ $/, '\u00a0'));
        range.deleteContents();
        range.insertNode(node);
        editor.selection.setCursorLocation(node, caret + 1);
      });
    },
  });
}
