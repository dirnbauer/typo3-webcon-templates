/*
 * A deliberately tiny DOM for `node --test` (no npm dependencies).
 *
 * It implements exactly what the runtime modules in Resources/Public/Js/ use:
 * elements built with h(), attributes, dataset, classList, hidden/disabled/
 * checked reflection, compound selectors (tag, #id, .class, [attr], [attr=v],
 * comma lists — no combinators), bubbling events, focus, <dialog>
 * showModal()/close(), layout rectangles set by the test (+ offsetHeight),
 * inline style properties, text nodes (createTextNode, replaceWith),
 * scrollIntoView / window.scrollTo recorders, scrollY, matchMedia,
 * IntersectionObserver, localStorage, CSS.supports, URL/history and
 * requestAnimationFrame. Anything else is out of scope on purpose: if a module
 * needs more, it is probably doing too much.
 */

class ShimEvent {
    constructor(type, init = {}) {
        this.type = type;
        this.bubbles = init.bubbles ?? false;
        this.detail = init.detail ?? null;
        this.key = init.key ?? '';
        this.matches = init.matches ?? false;
        this.data = init.data;
        this.defaultPrevented = false;
        this.target = null;
        this.currentTarget = null;
        this.propagationStopped = false;
    }

    preventDefault() {
        this.defaultPrevented = true;
    }

    stopPropagation() {
        this.propagationStopped = true;
    }
}

class Target {
    constructor() {
        this.listeners = new Map();
    }

    addEventListener(type, fn, options) {
        const once = typeof options === 'object' && options !== null && options.once === true;
        const list = this.listeners.get(type) ?? [];
        list.push({ fn, once });
        this.listeners.set(type, list);
    }

    removeEventListener(type, fn) {
        const list = this.listeners.get(type) ?? [];
        this.listeners.set(type, list.filter((entry) => entry.fn !== fn));
    }

    fire(event) {
        event.currentTarget = this;
        for (const entry of [...(this.listeners.get(event.type) ?? [])]) {
            if (entry.once) {
                this.removeEventListener(event.type, entry.fn);
            }
            if (typeof entry.fn === 'function') {
                entry.fn.call(this, event);
            } else {
                entry.fn.handleEvent(event);
            }
        }
    }

    dispatchEvent(event) {
        event.target ??= this;
        let node = this;
        while (node) {
            node.fire(event);
            if (!event.bubbles || event.propagationStopped) {
                break;
            }
            node = node.parentNode ?? (node.isDocument ? node.defaultView : null);
        }
        return !event.defaultPrevented;
    }
}

const camelToData = (key) => 'data-' + key.replace(/[A-Z]/g, (c) => '-' + c.toLowerCase());
const dataToCamel = (name) => name.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase());

/** Parses one compound selector such as `button#a.b[data-x="y"]`. */
function parseCompound(selector) {
    const parts = { tag: null, id: null, classes: [], attrs: [] };
    const re = /([a-zA-Z][a-zA-Z0-9-]*)|#([\w-]+)|\.([\w-]+)|\[\s*([\w-]+)\s*(?:([~^$*|]?=)\s*(?:"([^"]*)"|'([^']*)'|([^\]\s]+)))?\s*\]/gy;
    let match;
    let index = 0;
    const source = selector.trim();
    while (index < source.length) {
        re.lastIndex = index;
        match = re.exec(source);
        if (!match) {
            throw new Error('dom-shim: unsupported selector "' + selector + '"');
        }
        index = re.lastIndex;
        if (match[1]) {
            parts.tag = match[1].toUpperCase();
        } else if (match[2]) {
            parts.id = match[2];
        } else if (match[3]) {
            parts.classes.push(match[3]);
        } else if (match[4]) {
            parts.attrs.push({ name: match[4], op: match[5] ?? null, value: match[6] ?? match[7] ?? match[8] ?? '' });
        }
    }
    return parts;
}

function matchesCompound(element, parts) {
    if (parts.tag && element.tagName !== parts.tag) return false;
    if (parts.id && element.getAttribute('id') !== parts.id) return false;
    for (const cls of parts.classes) {
        if (!element.classList.contains(cls)) return false;
    }
    for (const attr of parts.attrs) {
        if (!element.hasAttribute(attr.name)) return false;
        const actual = element.getAttribute(attr.name);
        if (attr.op === '=' && actual !== attr.value) return false;
        if (attr.op === '~=' && !actual.split(/\s+/).includes(attr.value)) return false;
        if (attr.op === '^=' && !actual.startsWith(attr.value)) return false;
        if (attr.op === '$=' && !actual.endsWith(attr.value)) return false;
        if (attr.op === '*=' && !actual.includes(attr.value)) return false;
    }
    return true;
}

class TextNode {
    constructor(text) {
        this.nodeType = 3;
        this.data = String(text);
        this.parentNode = null;
    }

    get textContent() {
        return this.data;
    }

    replaceWith(...nodes) {
        replaceNode(this, nodes);
    }
}

/** ChildNode.replaceWith for text nodes and elements (strings become text nodes). */
function replaceNode(node, nodes) {
    const parent = node.parentNode;
    if (!parent) return;
    const fresh = nodes.map((n) => (typeof n === 'string' ? new TextNode(n) : n));
    for (const n of fresh) {
        if (n.parentNode) n.parentNode.childNodes = n.parentNode.childNodes.filter((c) => c !== n);
        n.parentNode = parent;
    }
    const at = parent.childNodes.indexOf(node);
    parent.childNodes.splice(at, 1, ...fresh);
    node.parentNode = null;
}

/** Inline style: setProperty / removeProperty / getPropertyValue; removeAttribute('style') clears it. */
function inlineStyle() {
    const values = new Map();
    return {
        values,
        setProperty(name, value) { values.set(name, String(value)); },
        removeProperty(name) { values.delete(name); },
        getPropertyValue(name) { return values.get(name) ?? ''; },
    };
}

const BOOLEAN_PROPS = ['hidden', 'disabled', 'inert', 'open'];

class Element extends Target {
    constructor(document, tagName) {
        super();
        this.ownerDocument = document;
        this.tagName = tagName.toUpperCase();
        this.localName = tagName.toLowerCase();
        this.nodeType = 1;
        this.attrs = new Map();
        this.childNodes = [];
        this.parentNode = null;
        this.rect = { left: 0, top: 0, width: 0, height: 0 };
        this.scrollLeft = 0;
        this.scrollTop = 0;
        this.scrollWidth = 0;
        this.clientWidth = 0;
        this.scrollCalls = [];
        this.propValue = undefined;
        this.propChecked = undefined;
        const element = this;
        this.dataset = new Proxy({}, {
            get: (_, key) => (typeof key === 'string' ? element.getAttribute(camelToData(key)) ?? undefined : undefined),
            set: (_, key, value) => {
                element.setAttribute(camelToData(String(key)), String(value));
                return true;
            },
            deleteProperty: (_, key) => {
                element.removeAttribute(camelToData(String(key)));
                return true;
            },
            has: (_, key) => element.hasAttribute(camelToData(String(key))),
            ownKeys: () => [...element.attrs.keys()].filter((n) => n.startsWith('data-')).map(dataToCamel),
            getOwnPropertyDescriptor: (_, key) => (element.hasAttribute(camelToData(String(key)))
                ? { enumerable: true, configurable: true, value: element.getAttribute(camelToData(String(key))) }
                : undefined),
        });
        this.style = inlineStyle();
        this.scrollIntoViewCalls = [];
        for (const prop of BOOLEAN_PROPS) {
            Object.defineProperty(this, prop, {
                get: () => this.hasAttribute(prop),
                set: (value) => this.toggleAttribute(prop, Boolean(value)),
            });
        }
        if (this.tagName === 'DIALOG') {
            this.showModal = this.dialogShowModal;
            this.show = this.dialogShow;
            this.close = this.dialogClose;
        }
    }

    // attributes ------------------------------------------------------------
    getAttribute(name) {
        return this.attrs.has(name) ? this.attrs.get(name) : null;
    }

    setAttribute(name, value) {
        this.attrs.set(name, String(value));
    }

    removeAttribute(name) {
        this.attrs.delete(name);
        if (name === 'style') this.style.values.clear();
    }

    hasAttribute(name) {
        return this.attrs.has(name);
    }

    toggleAttribute(name, force) {
        const on = force === undefined ? !this.hasAttribute(name) : force;
        if (on) {
            if (!this.hasAttribute(name)) this.setAttribute(name, '');
        } else {
            this.removeAttribute(name);
        }
        return on;
    }

    getAttributeNames() {
        return [...this.attrs.keys()];
    }

    get id() {
        return this.getAttribute('id') ?? '';
    }

    set id(value) {
        this.setAttribute('id', value);
    }

    get className() {
        return this.getAttribute('class') ?? '';
    }

    get classList() {
        const element = this;
        const read = () => (element.getAttribute('class') ?? '').split(/\s+/).filter(Boolean);
        const write = (list) => element.setAttribute('class', list.join(' '));
        return {
            contains: (c) => read().includes(c),
            add: (...cs) => write([...new Set([...read(), ...cs])]),
            remove: (...cs) => write(read().filter((c) => !cs.includes(c))),
            toggle: (c, force) => {
                const on = force === undefined ? !read().includes(c) : Boolean(force);
                if (on) write([...new Set([...read(), c])]);
                else write(read().filter((x) => x !== c));
                return on;
            },
        };
    }

    get tabIndex() {
        const value = this.getAttribute('tabindex');
        return value === null ? -1 : Number(value);
    }

    set tabIndex(value) {
        this.setAttribute('tabindex', String(value));
    }

    get href() {
        return this.getAttribute('href') ?? '';
    }

    get hash() {
        const href = this.getAttribute('href') ?? '';
        const at = href.indexOf('#');
        return at >= 0 ? href.slice(at) : '';
    }

    get type() {
        return (this.getAttribute('type') ?? (this.tagName === 'BUTTON' ? 'submit' : 'text')).toLowerCase();
    }

    get name() {
        return this.getAttribute('name') ?? '';
    }

    get alt() {
        return this.getAttribute('alt') ?? '';
    }

    set alt(value) {
        this.setAttribute('alt', value);
    }

    get src() {
        return this.getAttribute('src') ?? '';
    }

    set src(value) {
        this.setAttribute('src', value);
    }

    get value() {
        if (this.tagName === 'SELECT') {
            const selected = this.querySelectorAll('option').find((o) => o.selected) ?? this.querySelector('option');
            return selected ? selected.value : '';
        }
        if (this.propValue !== undefined) return this.propValue;
        if (this.tagName === 'OPTION' && !this.hasAttribute('value')) return this.textContent;
        return this.getAttribute('value') ?? (this.type === 'checkbox' || this.type === 'radio' ? 'on' : '');
    }

    set value(v) {
        if (this.tagName === 'SELECT') {
            for (const option of this.querySelectorAll('option')) option.selected = option.value === String(v);
            return;
        }
        this.propValue = String(v);
    }

    get selected() {
        return this.propSelected ?? this.hasAttribute('selected');
    }

    set selected(v) {
        this.propSelected = Boolean(v);
    }

    get checked() {
        return this.propChecked ?? this.hasAttribute('checked');
    }

    set checked(v) {
        this.propChecked = Boolean(v);
        if (v && this.type === 'radio' && this.name) {
            for (const other of this.ownerDocument.querySelectorAll('input')) {
                if (other !== this && other.type === 'radio' && other.name === this.name) other.propChecked = false;
            }
        }
    }

    /** label.control as in the HTML spec (for= or the first nested input). */
    get control() {
        if (this.tagName !== 'LABEL') return undefined;
        const target = this.getAttribute('for');
        return target ? this.ownerDocument.getElementById(target) : this.querySelector('input');
    }

    // tree ------------------------------------------------------------------
    get children() {
        return this.childNodes.filter((n) => n.nodeType === 1);
    }

    get firstElementChild() {
        return this.children[0] ?? null;
    }

    get parentElement() {
        return this.parentNode && this.parentNode.nodeType === 1 ? this.parentNode : null;
    }

    get isConnected() {
        let node = this;
        while (node.parentNode) node = node.parentNode;
        return node.isDocument === true;
    }

    append(...nodes) {
        for (const node of nodes) {
            const child = typeof node === 'string' ? new TextNode(node) : node;
            child.parentNode?.childNodes && (child.parentNode.childNodes = child.parentNode.childNodes.filter((n) => n !== child));
            child.parentNode = this;
            this.childNodes.push(child);
        }
    }

    appendChild(node) {
        this.append(node);
        return node;
    }

    insertBefore(node, reference) {
        if (node.parentNode) node.parentNode.childNodes = node.parentNode.childNodes.filter((n) => n !== node);
        node.parentNode = this;
        const at = reference ? this.childNodes.indexOf(reference) : -1;
        if (at < 0) this.childNodes.push(node);
        else this.childNodes.splice(at, 0, node);
        return node;
    }

    remove() {
        if (this.parentNode) {
            this.parentNode.childNodes = this.parentNode.childNodes.filter((n) => n !== this);
            this.parentNode = null;
        }
    }

    contains(node) {
        for (let n = node; n; n = n.parentNode) {
            if (n === this) return true;
        }
        return false;
    }

    get textContent() {
        return this.childNodes.map((n) => n.textContent).join('');
    }

    set textContent(text) {
        for (const n of this.childNodes) n.parentNode = null;
        this.childNodes = [];
        if (text !== '' && text !== null && text !== undefined) this.append(String(text));
    }

    descendants() {
        const out = [];
        const walk = (node) => {
            for (const child of node.children) {
                out.push(child);
                walk(child);
            }
        };
        walk(this);
        return out;
    }

    matches(selector) {
        return selector.split(',').some((part) => matchesCompound(this, parseCompound(part)));
    }

    closest(selector) {
        for (let n = this; n && n.nodeType === 1; n = n.parentNode) {
            if (n.matches(selector)) return n;
        }
        return null;
    }

    querySelectorAll(selector) {
        const compounds = selector.split(',').map(parseCompound);
        return this.descendants().filter((el) => compounds.some((c) => matchesCompound(el, c)));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    // behaviour -------------------------------------------------------------
    focus() {
        const doc = this.ownerDocument;
        doc.activeElement = this;
        this.dispatchEvent(new ShimEvent('focus'));
    }

    blur() {
        if (this.ownerDocument.activeElement === this) this.ownerDocument.activeElement = this.ownerDocument.body;
    }

    click() {
        if (this.disabled) return;
        const event = new ShimEvent('click', { bubbles: true });
        const proceed = this.dispatchEvent(event);
        if (!proceed) return;
        if (this.tagName === 'LABEL' && this.control) {
            this.control.click();
        } else if (this.tagName === 'INPUT' && (this.type === 'radio' || this.type === 'checkbox')) {
            this.checked = this.type === 'radio' ? true : !this.checked;
            this.dispatchEvent(new ShimEvent('change', { bubbles: true }));
        }
    }

    get offsetHeight() {
        return this.rect.height;
    }

    scrollIntoView(options) {
        this.scrollIntoViewCalls.push(options ?? {});
    }

    replaceWith(...nodes) {
        replaceNode(this, nodes);
    }

    getBoundingClientRect() {
        const { left, top, width, height } = this.rect;
        return { left, top, width, height, right: left + width, bottom: top + height, x: left, y: top };
    }

    scrollBy(options) {
        this.scrollCalls.push({ kind: 'by', ...options });
        this.scrollLeft += options.left ?? 0;
    }

    scrollTo(options) {
        this.scrollCalls.push({ kind: 'to', ...options });
        this.scrollLeft = options.left ?? this.scrollLeft;
    }

    // <dialog> --------------------------------------------------------------
    dialogShowModal() {
        if (this.open) return;
        this.open = true;
        this.ownerDocument.modal = this;
    }

    dialogShow() {
        this.open = true;
    }

    dialogClose(returnValue) {
        if (!this.open) return;
        this.open = false;
        this.returnValue = returnValue ?? '';
        if (this.ownerDocument.modal === this) this.ownerDocument.modal = null;
        this.dispatchEvent(new ShimEvent('close'));
    }
}

class Storage {
    constructor() {
        this.map = new Map();
    }

    getItem(key) {
        return this.map.has(key) ? this.map.get(key) : null;
    }

    setItem(key, value) {
        this.map.set(key, String(value));
    }

    removeItem(key) {
        this.map.delete(key);
    }
}

class Document extends Target {
    constructor(window) {
        super();
        this.isDocument = true;
        this.defaultView = window;
        this.readyState = 'complete';
        this.documentElement = new Element(this, 'html');
        this.documentElement.parentNode = this;
        this.head = new Element(this, 'head');
        this.body = new Element(this, 'body');
        this.documentElement.append(this.head, this.body);
        this.activeElement = this.body;
        this.modal = null;
        this.currentScript = null;
    }

    get children() {
        return [this.documentElement];
    }

    createElement(tag) {
        return new Element(this, tag);
    }

    createTextNode(text) {
        return new TextNode(text);
    }

    getElementById(id) {
        return this.documentElement.descendants().find((el) => el.getAttribute('id') === id) ?? null;
    }

    querySelectorAll(selector) {
        const compounds = selector.split(',').map(parseCompound);
        return [this.documentElement, ...this.documentElement.descendants()].filter((el) => compounds.some((c) => matchesCompound(el, c)));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    matches() {
        return false;
    }
}

/**
 * Creates a fresh window + document and installs them (and the browser
 * globals the modules read) on globalThis. Returns helpers for the test.
 */
export function installDom(options = {}) {
    const media = { ...(options.media ?? {}) };
    const mediaLists = new Map();
    const window = new Target();
    const document = new Document(window);
    const observers = [];
    const frames = [];
    const supports = { hasSelector: options.hasSelector ?? true };

    class IntersectionObserver {
        constructor(callback, init) {
            this.callback = callback;
            this.init = init;
            this.targets = new Set();
            observers.push(this);
        }

        observe(target) {
            this.targets.add(target);
        }

        unobserve(target) {
            this.targets.delete(target);
        }

        disconnect() {
            this.targets.clear();
        }

        /** Test helper: report `targets` as intersecting. */
        trigger(targets, isIntersecting = true) {
            this.callback(targets.map((target) => ({ target, isIntersecting })), this);
        }
    }

    const matchMedia = (query) => {
        if (!mediaLists.has(query)) {
            const list = new Target();
            Object.defineProperty(list, 'matches', { get: () => Boolean(media[query]) });
            list.media = query;
            mediaLists.set(query, list);
        }
        return mediaLists.get(query);
    };

    const location = new URL(options.url ?? 'https://example.test/templates/demo/');
    const history = {
        replaced: [],
        replaceState(_state, _title, url) {
            const next = new URL(url, location.href);
            location.search = next.search;
            location.hash = next.hash;
            this.replaced.push(next.href);
        },
    };

    const storage = options.storageThrows
        ? { getItem() { throw new Error('SecurityError'); }, setItem() { throw new Error('SecurityError'); }, removeItem() {} }
        : new Storage();

    const globals = {
        window,
        document,
        location,
        history,
        matchMedia,
        innerHeight: options.innerHeight ?? 800,
        innerWidth: options.innerWidth ?? 1280,
        scrollY: options.scrollY ?? 0,
        scrollCalls: [],
        scrollTo(options) {
            globalThis.scrollCalls.push(options);
        },
        requestAnimationFrame: (fn) => {
            frames.push(fn);
            return frames.length;
        },
        cancelAnimationFrame: () => {},
        CSS: { supports: (query) => (query.startsWith('selector(:has') ? supports.hasSelector : true) },
        Event: ShimEvent,
        CustomEvent: ShimEvent,
        KeyboardEvent: ShimEvent,
        HTMLElement: Element,
        addEventListener: window.addEventListener.bind(window),
        removeEventListener: window.removeEventListener.bind(window),
        dispatchEvent: window.dispatchEvent.bind(window),
    };
    if (options.intersectionObserver !== false) globals.IntersectionObserver = IntersectionObserver;
    Object.defineProperty(globalThis, 'localStorage', { configurable: true, get: () => storage });
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: options.navigator ?? {} });
    for (const [key, value] of Object.entries(globals)) {
        Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
    }
    if (options.intersectionObserver === false) delete globalThis.IntersectionObserver;
    Object.assign(window, globals, { localStorage: storage, navigator: globalThis.navigator, addEventListener: window.addEventListener.bind(window) });
    window.parent = window;
    window.top = window;
    Object.defineProperty(globalThis, 'self', { configurable: true, writable: true, value: globalThis });
    if (options.veInfo) window.veInfo = options.veInfo;
    document.documentElement.setAttribute('lang', options.lang ?? 'en');

    /** h('button', {'data-x': ''}, 'label', child) */
    const h = (tag, attributes = {}, ...children) => {
        const element = document.createElement(tag);
        for (const [name, value] of Object.entries(attributes)) {
            if (value === false || value === null || value === undefined) continue;
            element.setAttribute(name, value === true ? '' : value);
        }
        element.append(...children.flat());
        return element;
    };

    return {
        window,
        document,
        h,
        observers,
        storage,
        history,
        location,
        /** Flip a media query and fire its change listeners. */
        setMedia(query, matches) {
            media[query] = matches;
            const list = matchMedia(query);
            list.dispatchEvent(new ShimEvent('change', { matches }));
        },
        /** Run queued requestAnimationFrame callbacks. */
        flushFrames() {
            while (frames.length) frames.shift()(0);
        },
        key(target, key) {
            const event = new ShimEvent('keydown', { bubbles: true, key });
            target.dispatchEvent(event);
            return event;
        },
        fire(target, type, init = {}) {
            const event = new ShimEvent(type, { bubbles: true, ...init });
            target.dispatchEvent(event);
            return event;
        },
        Event: ShimEvent,
    };
}

/** Fresh module instance per test file state: import with a cache-busting query. */
let counter = 0;
export async function freshImport(relativePath) {
    counter += 1;
    const url = new URL(relativePath, import.meta.url);
    url.search = '?shim=' + counter;
    return import(url.href);
}
