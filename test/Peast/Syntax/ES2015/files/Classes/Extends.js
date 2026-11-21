class Angry extends Person
{
    constructor() {
        super.speak("Go away!");
        super["speak"]("...");
        super();
    }
}