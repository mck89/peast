async function f() {
	class foo {
		static {
			await 0;
		}
	}
}
