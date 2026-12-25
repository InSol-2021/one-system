/**
 * Show a short message in the corner of the page.
 *
 * Messages contain names that people typed in, so they are only ever set as
 * text, never as HTML.
 */
export function toast(message, type = 'success') {
    const box = document.createElement('div');
    box.setAttribute('role', type === 'error' ? 'alert' : 'status');
    box.className = `os-alert ${type === 'error' ? 'os-alert-danger' : 'os-alert-success'} fixed top-4 right-4 z-50 max-w-sm shadow-lg`;

    const text = document.createElement('span');
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ml-2';
    close.setAttribute('aria-label', 'Close message');
    close.textContent = '×';
    close.addEventListener('click', () => box.remove());

    box.append(text, close);
    document.body.appendChild(box);
    setTimeout(() => box.remove(), 6000);
}
