class foo {
	a = function() {
		return arguments;
	};
	b = {
		m() {
			return arguments;
		}
	};
	c = this.arguments;
	[arguments] = 1;
}
