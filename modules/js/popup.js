import { byId, destroy, place } from './dom.js';
import { tplModal } from './tpls.js';
function animationsOver(element) {
    return Promise.allSettled(element.getAnimations({ subtree: true }).map((animation) => animation.finished));
}
export class Modal {
    constructor(name, params) {
        this.resize = () => this.adjustSize();
        this.closing = false;
        this.id = `popin_${name}`;
        destroy(`${this.id}_container`);
        const container = place(tplModal(this.id, params.title, params.content), 'ebd-body');
        if (params.alignTop)
            container.classList.add('alignTop');
        this.openFrom = params.openFrom;
        this.adjustSize();
        window.addEventListener('resize', this.resize);
        byId(`${this.id}_close`).addEventListener('click', (event) => {
            event.preventDefault();
            params.onClose();
        });
        [`${this.id}_underlay`, `${this.id}_wrapper`].forEach((id) => byId(id).addEventListener('click', params.onClose));
        byId(this.id).addEventListener('click', (event) => event.stopPropagation());
    }
    element() {
        return byId(`${this.id}_container`);
    }
    adjustSize() {
        const container = this.element();
        const body = byId('ebd-body').getBoundingClientRect();
        container?.style.setProperty('--popin-width', `${body.width}px`);
        container?.style.setProperty('--popin-height', `${body.height}px`);
    }
    aim(container) {
        const target = byId(this.openFrom)?.getBoundingClientRect();
        const x = target ? target.left + target.width / 2 : window.innerWidth / 2;
        const y = target ? target.top + target.height / 2 : window.innerHeight / 2;
        container.style.setProperty('--from-x', `${x}px`);
        container.style.setProperty('--from-y', `${y}px`);
    }
    show() {
        const container = this.element();
        if (!container || this.closing)
            return;
        this.adjustSize();
        this.aim(container);
        container.classList.remove('opening');
        void container.offsetWidth;
        container.classList.add('open', 'opening');
    }
    async destroy() {
        const container = this.element();
        if (!container || this.closing)
            return;
        this.closing = true;
        this.aim(container);
        container.classList.remove('opening');
        void container.offsetWidth;
        if (container.classList.contains('open')) {
            container.classList.add('closing');
            await animationsOver(container);
        }
        window.removeEventListener('resize', this.resize);
        container.remove();
    }
}
export class DialogManager {
    constructor() {
        this.open = new Map();
    }
    add(id, priority, dialog) {
        this.open.set(id, { dialog, priority });
        this.showFirst();
    }
    remove(id) {
        const entry = this.open.get(id);
        if (!entry)
            return;
        entry.dialog.destroy();
        this.open.delete(id);
        this.showFirst();
    }
    showFirst() {
        const [first] = [...this.open.values()].sort((a, b) => a.priority - b.priority);
        first?.dialog.show();
    }
}
