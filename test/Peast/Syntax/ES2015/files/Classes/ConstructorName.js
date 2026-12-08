class A extends B {
    'constructor'() { super(); }
    static constructor() {}
    static get constructor() {}
    ["constructor"]() {}
}
x = { get constructor() {}, set constructor(v) {} };
