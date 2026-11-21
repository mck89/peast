function f() { new.target; }
class A extends B {
  constructor() { super(); }
  m() { return super.x; }
  static { super.y; }
  x = new.target;
}
class C { m() { return () => super.x; } }
({ m() { return super.x; } });