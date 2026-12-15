class A extends B {
    constructor() {
        new (super());
        new super.x();
        new super["y"];
    }
}