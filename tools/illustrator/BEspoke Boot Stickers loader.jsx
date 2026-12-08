// Puts "BEspoke Boot Stickers" on Illustrator's File > Scripts menu.
//
// Copy this file into Illustrator's Scripts folder, renamed
// "BEspoke Boot Stickers.jsx" (that name is what the menu shows):
//   C:\Program Files\Adobe\Adobe Illustrator 2027\Presets\en_GB\Scripts
// and restart Illustrator. It runs the copy on the NAS, so an updated
// script there takes effect without copying anything again. Away from the
// office it runs the same file from Synology Drive instead.

#target illustrator

(function () {
    var where = '/BEspokesports Web/BEspoke Customiser/BEspoke Boot Stickers.jsx';
    var nas = new File('//DS718/nld/BEspoke' + where);
    var drive = new File(String($.getenv('USERPROFILE') || '').replace(/\\/g, '/') + '/SynologyDrive/BEspoke' + where);
    var real = nas.exists ? nas : drive;
    if (!real.exists) {
        alert('BEspoke Boot Stickers\n\nCannot find the script on the NAS or in Synology Drive:\n' + nas.fsName + '\n' + drive.fsName);
        return;
    }
    $.evalFile(real);
})();
