async function f() {
	class A {
		[await 1] = 1;
		x = await;
	}
}
function* g() {
	class B {
		[yield] = 1;
	}
}
class C {
	static {
		class D {
			x = await;
		}
	}
}
