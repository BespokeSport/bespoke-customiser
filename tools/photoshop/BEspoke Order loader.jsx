// Puts "BEspoke Order" on Photoshop's File > Scripts menu.
//
// Copy this file into Photoshop's Presets\Scripts folder, renamed
// "BEspoke Order.jsx" (that name is what the menu shows), and restart
// Photoshop. It runs the copy on the NAS, so an updated script there takes
// effect without copying anything again.

#target photoshop

(function () {
    var real = new File('//DS718/nld/BEspoke/BEspokesports Web/BEspoke Customiser/BEspoke Order.jsx');
    if (!real.exists) {
        alert('BEspoke Order\n\nCannot reach the script on the NAS:\n' + real.fsName + '\n\nIs the NAS connected?');
        return;
    }
    $.evalFile(real);
})();
