class A {
	#p;
	#q;
	m(a, b) {
		a && #p in b;
		a === #p in b;
		#p in a || #q in b;
		a ?? #p in b;
		a | #p in b;
	}
}
