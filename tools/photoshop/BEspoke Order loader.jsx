// Puts "BEspoke Order" on Photoshop's File > Scripts menu.
//
// Copy this file into Photoshop's Presets\Scripts folder, renamed
// "BEspoke Order.jsx" (that name is what the menu shows), and restart
// Photoshop. It runs the copy on the NAS, so an updated script there takes
// effect without copying anything again. Away from the office it runs the
// same file from Synology Drive instead (6 Dec 2026).

#target photoshop

(function () {
    var where = '/BEspokesports Web/BEspoke Customiser/BEspoke Order.jsx';
    var nas = new File('//DS718/nld/BEspoke' + where);
    var drive = new File(String($.getenv('USERPROFILE') || '').replace(/\\/g, '/') + '/SynologyDrive/BEspoke' + where);
    var real = nas.exists ? nas : drive;
    if (!real.exists) {
        alert('BEspoke Order\n\nCannot find the script on the NAS or in Synology Drive:\n' + nas.fsName + '\n' + drive.fsName);
        return;
    }
    $.evalFile(real);
})();
