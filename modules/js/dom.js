export function byId(id) {
    return document.getElementById(id);
}
export function all(selector) {
    return Array.from(document.querySelectorAll(selector));
}
export function destroy(id) {
    byId(id)?.remove();
}
export function place(html, parent, position = 'last') {
    const container = typeof parent === 'string' ? byId(parent) : parent;
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const element = template.content.firstElementChild;
    if (position === 'first') {
        container.prepend(element);
    }
    else {
        container.append(element);
    }
    return element;
}
export function isTouchDevice() {
    return window.matchMedia('(pointer: coarse)').matches || window.orientation !== undefined;
}
export function onClick(element, handler) {
    element.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        handler();
    });
}
export function replayClass(element, className) {
    element.classList.remove(className);
    void element.offsetWidth;
    element.classList.add(className);
}
export function waitForDisappearance(selector, timeout = 5000) {
    return new Promise((resolve) => {
        const check = (left) => {
            if (document.querySelector(selector) === null || left < 0) {
                resolve();
            }
            else {
                setTimeout(() => check(left - 100), 100);
            }
        };
        check(timeout);
    });
}
