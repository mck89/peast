class foo{
	static {
		this.test = async () => await fn();
		this.test2 = async function() {
			await fn();
		};
	}
}
