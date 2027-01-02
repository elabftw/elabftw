/**
 * @license AGPL-3.0
 * @package elabftw
 */
import type { Editor } from 'tinymce/tinymce';
import { inTexFormula, isTexTrigger, texInsertion, texLabel, texSuggestions } from './texCompletion';

export function enableTinyTexCompletion(editor: Editor): void {
  editor.ui.registry.addAutocompleter('tex', {
    trigger: '\\',
    minChars: 1,
    columns: 1,
    matches: (range, _text, pattern) => {
      if (editor.composing || !editor.selection.isCollapsed() || !texSuggestions(pattern).length) return false;
      if (editor.dom.getParent(range.startContainer, 'pre, code, .mathjax-ignore')) return false;

      // Include surrounding inline formatting, but never inherit math from another paragraph or cell.
      const block = editor.dom.getParent(range.startContainer, editor.dom.isBlock);
      if (!block) return false;
      const prefix = range.cloneRange();
      prefix.selectNodeContents(block);
      prefix.setEnd(range.startContainer, range.startOffset);
      const before = prefix.toString();
      return isTexTrigger(before) && inTexFormula(before, 'html');
    },
    fetch: async pattern => texSuggestions(pattern).map(command => ({
      type: 'autocompleteitem',
      value: command,
      text: texLabel(command),
    })),
    onAction: (api, range, command) => {
      api.hide();
      // TinyMCE debounces lookups. The user may have typed past the displayed suggestion.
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
