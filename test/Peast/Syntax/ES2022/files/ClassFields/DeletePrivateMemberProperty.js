class A {
    #a;
    m() {
        delete this.#a.b;
        delete (this.#a)[0];
        delete this?.#a.b;
    }
}