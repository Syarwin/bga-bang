export function byId(id: string): HTMLElement | null {
    return document.getElementById(id);
}

export function all(selector: string): HTMLElement[] {
    return Array.from(document.querySelectorAll<HTMLElement>(selector));
}

export function destroy(id: string): void {
    byId(id)?.remove();
}

export function place(html: string, parent: Element | string, position: 'first' | 'last' = 'last'): HTMLElement {
    const container = typeof parent === 'string' ? byId(parent)! : parent;
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const element = template.content.firstElementChild as HTMLElement;
    if (position === 'first') {
        container.prepend(element);
    } else {
        container.append(element);
    }
    return element;
}

/** As BGA's client tells a phone or a tablet */
export function isTouchDevice(): boolean {
    return window.matchMedia('(pointer: coarse)').matches || window.orientation !== undefined;
}

/** Clicks that must not reach what is underneath */
export function onClick(element: Element, handler: () => void): void {
    element.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        handler();
    });
}

/** Restarts a CSS animation the element may still be running */
export function replayClass(element: HTMLElement, className: string): void {
    element.classList.remove(className);
    void element.offsetWidth;
    element.classList.add(className);
}

export function waitForDisappearance(selector: string, timeout: number = 5000): Promise<void> {
    return new Promise((resolve) => {
        const check = (left: number) => {
            if (document.querySelector(selector) === null || left < 0) {
                resolve();
            } else {
                setTimeout(() => check(left - 100), 100);
            }
        };
        check(timeout);
    });
}
