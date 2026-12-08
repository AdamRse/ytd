// EventSource factice : les tests déclenchent les événements à la main.
export class FakeEventSource {
    static CONNECTING = 0;
    static OPEN = 1;
    static CLOSED = 2;
    static instances = [];

    constructor(url) {
        this.url = url;
        this.readyState = FakeEventSource.CONNECTING;
        this.listeners = {};
        FakeEventSource.instances.push(this);
    }

    addEventListener(type, listener) {
        (this.listeners[type] ??= []).push(listener);
    }

    close() {
        this.readyState = FakeEventSource.CLOSED;
    }

    emit(type, data) {
        for (const listener of this.listeners[type] ?? []) {
            listener(data === undefined ? {} : { data: JSON.stringify(data) });
        }
    }

    static last() {
        return FakeEventSource.instances.at(-1);
    }
}
