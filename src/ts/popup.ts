import { byId, destroy, place } from './dom.js';
import { tplModal } from './tpls.js';

export interface Dialog {
    show(): void;
    destroy(): void;
}

interface ModalParams {
    title: string;
    content: string;
    /** The element it grows from */
    openFrom: string;
    onClose: () => void;
    alignTop?: boolean;
}

function animationsOver(element: HTMLElement): Promise<unknown> {
    return Promise.allSettled(element.getAnimations({ subtree: true }).map((animation) => animation.finished));
}

/** A popin over the board, closed by its cross or by a click around it */
export class Modal implements Dialog {
    private readonly id: string;
    private readonly resize = () => this.adjustSize();
    private closing = false;
    private readonly openFrom: string;

    constructor(name: string, params: ModalParams) {
        this.id = `popin_${name}`;
        destroy(`${this.id}_container`);
        const container = place(tplModal(this.id, params.title, params.content), 'ebd-body');
        if (params.alignTop) container.classList.add('alignTop');
        this.openFrom = params.openFrom;
        this.adjustSize();
        window.addEventListener('resize', this.resize);

        byId(`${this.id}_close`)!.addEventListener('click', (event) => {
            event.preventDefault();
            params.onClose();
        });
        [`${this.id}_underlay`, `${this.id}_wrapper`].forEach((id) => byId(id)!.addEventListener('click', params.onClose));
        byId(this.id)!.addEventListener('click', (event) => event.stopPropagation());
    }

    private element(): HTMLElement | null {
        return byId(`${this.id}_container`);
    }

    private adjustSize(): void {
        const container = this.element();
        const body = byId('ebd-body')!.getBoundingClientRect();
        container?.style.setProperty('--popin-width', `${body.width}px`);
        container?.style.setProperty('--popin-height', `${body.height}px`);
    }

    private aim(container: HTMLElement): void {
        const target = byId(this.openFrom)?.getBoundingClientRect();
        const x = target ? target.left + target.width / 2 : window.innerWidth / 2;
        const y = target ? target.top + target.height / 2 : window.innerHeight / 2;
        container.style.setProperty('--from-x', `${x}px`);
        container.style.setProperty('--from-y', `${y}px`);
    }

    show(): void {
        const container = this.element();
        if (!container || this.closing) return;

        this.adjustSize();
        this.aim(container);
        container.classList.remove('opening');
        void container.offsetWidth;
        container.classList.add('open', 'opening');
    }

    async destroy(): Promise<void> {
        const container = this.element();
        if (!container || this.closing) return;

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

/** Of the dialogs that are open, shows the one with the lowest priority number */
export class DialogManager {
    private readonly open = new Map<string, { dialog: Dialog; priority: number }>();

    add(id: string, priority: number, dialog: Dialog): void {
        this.open.set(id, { dialog, priority });
        this.showFirst();
    }

    remove(id: string): void {
        const entry = this.open.get(id);
        if (!entry) return;

        entry.dialog.destroy();
        this.open.delete(id);
        this.showFirst();
    }

    private showFirst(): void {
        const [first] = [...this.open.values()].sort((a, b) => a.priority - b.priority);
        first?.dialog.show();
    }
}
