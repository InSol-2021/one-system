/** Renders a Vue app without a DOM. A node is `{ text }` or `{ children }`. */
import { createRenderer } from 'vue';

const { createApp } = createRenderer({
  createElement: () => ({ children: [] }),
  createText: (text) => ({ text }),
  createComment: () => ({ text: '' }),
  setText: (node, text) => {
    node.text = text;
  },
  setElementText: (node, text) => {
    node.children = [{ text, parent: node }];
  },
  insert(node, parent, anchor) {
    remove(node);
    const position = anchor ? parent.children.indexOf(anchor) : parent.children.length;
    parent.children.splice(position, 0, node);
    node.parent = parent;
  },
  remove,
  parentNode: (node) => node.parent,
  nextSibling: (node) => node.parent.children[node.parent.children.indexOf(node) + 1] ?? null,
  patchProp() {},
});

function remove(node) {
  const siblings = node.parent?.children;
  siblings?.splice(siblings.indexOf(node), 1);
  node.parent = null;
}

const textOf = (node) => node.text ?? node.children.map(textOf).join('');

/** @returns `{ app, text() }`: the app, to be mounted with `app.mount(root)`, and what it shows. */
export function createTextApp(component) {
  const root = { children: [] };
  const app = createApp(component);
  return { app, mount: () => app.mount(root), text: () => textOf(root) };
}
