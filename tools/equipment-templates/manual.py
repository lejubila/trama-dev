"""Templates written by hand, for the kinds the library covers badly or not at
all (PCs, printers, displays, PBX, access control, wall outlets, VMs…).

Ports are given as a compact string of comma separated tokens:
    NAME[*N]:SPEC[+pd|+pse]
*N makes N numbered ports. SPEC: 100m 1g 2g5 5g 10g (RJ45), sfp sfp+ (slots),
sc lc (fixed fiber, 1G), sc100 (100M), wifi, bt, fxs fxo (RJ11), key (keystone
copper), keylc (keystone fiber LC), nic (virtual NIC), kvm (RJ45 KVM port),
ser (RJ45 serial), db9 (DB9 serial), con (serial, connector unknown),
in/X out/X flt/X (power inlet, outlet, filtered-only outlet with connector X).

Rows: (type, vendor, [models], ports, {u: rack units, mounted: bool, desc,
source: where the data comes from, when it was checked,
rev: raise it when a template already distributed changes}).
"""

WIFI = 'Wi-Fi:wifi'
PC = 'LAN:1g'


def eth(first, count, spec):
    """NethSecurity names its ports eth0, eth1…"""
    return ','.join(f'eth{i}:{spec}' for i in range(first, first + count))


NETHSHOP = 'Porte da nethshop.nethesis.it (dicembre 2026), con i nomi usati da NethSecurity. Il produttore può cambiare le specifiche senza preavviso.'
PCW = 'LAN:1g,' + WIFI

ROWS = [
    # ------------------------------------------------------------ computers
    ('computer', 'Generico', ['PC desktop – 1 LAN'], PC, {}),
    ('computer', 'Generico', ['PC desktop – 1 LAN + Wi-Fi'], PCW, {}),
    ('computer', 'Generico', ['Workstation – 2 LAN'], 'LAN *2:1g', {}),
    ('computer', 'Generico', ['Mini PC – 1 LAN 2.5G + Wi-Fi'], 'LAN:2g5,' + WIFI, {}),
    ('computer', 'Generico', ['Thin client', 'Registratore di cassa / POS', 'PC industriale – 2 LAN'], PC, {}),
    ('computer', 'Dell', ['OptiPlex 3000 Micro', 'OptiPlex 3000 SFF', 'OptiPlex 5000 Micro', 'OptiPlex 5000 SFF', 'OptiPlex 7010 Micro', 'OptiPlex 7010 Tower', 'OptiPlex 7020 Micro', 'OptiPlex 7020 SFF', 'OptiPlex 7020 Tower', 'OptiPlex All-in-One 7420', 'Pro Micro QCM1250', 'Pro Slim QCS1250', 'Pro Tower QCT1250', 'Precision 3260 Compact', 'Precision 3460 SFF', 'Precision 3680 Tower', 'Vostro 3030 SFF', 'Vostro 3030 Tower'], PC, {}),
    ('computer', 'HP', ['Pro Mini 400 G9', 'Pro SFF 400 G9', 'Pro Tower 400 G9', 'Pro Tower 290 G9', 'Elite Mini 600 G9', 'Elite SFF 600 G9', 'Elite Tower 600 G9', 'Elite Mini 800 G9', 'Elite SFF 800 G9', 'Elite Tower 800 G9', 'EliteOne 840 G9 All-in-One', 'ProOne 440 G9 All-in-One', 'Z2 Mini G9', 'Z2 SFF G9', 'Z2 Tower G9', 'Elite t755 Thin Client'], PC, {}),
    ('computer', 'Lenovo', ['ThinkCentre M70s Gen 5', 'ThinkCentre M70t Gen 5', 'ThinkCentre M80q Gen 4', 'ThinkCentre M90q Gen 5', 'ThinkCentre M90s Gen 5', 'ThinkCentre M90t Gen 5', 'ThinkCentre M75s Gen 5', 'ThinkCentre neo 50q Gen 4', 'ThinkCentre neo 50s Gen 4', 'ThinkCentre neo 50t Gen 5', 'ThinkStation P3 Tiny', 'ThinkStation P3 Tower'], PC, {}),
    ('computer', 'ASUS', ['NUC 13 Pro', 'NUC 14 Pro'], 'LAN:2g5,' + WIFI, {}),
    ('computer', 'ASUS', ['ExpertCenter D5 SFF', 'ExpertCenter D7 SFF', 'ExpertCenter D7 Tower'], PC, {}),
    ('computer', 'Acer', ['Veriton X', 'Veriton S', 'Veriton N'], PC, {}),
    ('computer', 'Apple', ['iMac 24" M4'], PCW, {'desc': 'La porta Ethernet è sull’alimentatore ed è presente solo su alcune configurazioni.'}),

    # ------------------------------------------------------------ notebooks
    ('notebook', 'Generico', ['Notebook – LAN + Wi-Fi'], PCW, {}),
    ('notebook', 'Generico', ['Notebook – solo Wi-Fi'], WIFI, {}),
    ('notebook', 'Generico', ['Tablet'], WIFI, {}),
    ('notebook', 'Lenovo', ['ThinkPad T14 Gen 5', 'ThinkPad T14 Gen 6', 'ThinkPad T16 Gen 3', 'ThinkPad L14 Gen 5', 'ThinkPad L14 Gen 6', 'ThinkPad L16 Gen 1', 'ThinkPad E14 Gen 6', 'ThinkPad E14 Gen 7', 'ThinkPad E16 Gen 2', 'ThinkPad P14s Gen 5', 'ThinkPad P16s Gen 3'], PCW, {}),
    ('notebook', 'Lenovo', ['ThinkPad X1 Carbon Gen 12', 'ThinkPad X1 Carbon Gen 13', 'ThinkPad X13 Gen 5', 'ThinkPad T14s Gen 5', 'ThinkPad X9 14'], WIFI, {}),
    ('notebook', 'Dell', ['Latitude 3450', 'Latitude 3550', 'Latitude 5450', 'Latitude 5550', 'Pro 16 Plus PB16250'], PCW, {}),
    ('notebook', 'Dell', ['Latitude 7350', 'Latitude 7450', 'XPS 13', 'XPS 14', 'XPS 16'], WIFI, {}),
    ('notebook', 'HP', ['ProBook 440 G11', 'ProBook 450 G11', 'ProBook 460 G11', 'EliteBook 640 G11', 'EliteBook 660 G11', 'ZBook Power 16 G11'], PCW, {}),
    ('notebook', 'HP', ['EliteBook 830 G11', 'EliteBook 840 G11', 'EliteBook 860 G11', 'EliteBook X G1a', 'ZBook Firefly 14 G11'], WIFI, {}),
    ('notebook', 'ASUS', ['ExpertBook B1 (B1502)', 'ExpertBook B3 (B3604)'], PCW, {}),
    ('notebook', 'ASUS', ['ExpertBook B9 OLED'], WIFI, {}),
    ('notebook', 'Acer', ['TravelMate P2 14', 'TravelMate P2 16', 'TravelMate P4 14'], PCW, {}),
    ('notebook', 'Fujitsu', ['Lifebook E5414', 'Lifebook E5514'], PCW, {}),
    ('notebook', 'Dynabook', ['Satellite Pro C50', 'Tecra A40-M'], PCW, {}),
    ('notebook', 'Microsoft', ['Surface Laptop 7', 'Surface Pro 11'], WIFI, {}),
    ('notebook', 'Apple', ['MacBook Air 13" M4', 'MacBook Air 15" M4', 'MacBook Pro 14" M4', 'MacBook Pro 16" M4'], WIFI, {}),

    # ---------------------------------------------------- displays and TVs
    ('tv', 'Generico', ['Smart TV'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Generico', ['Monitor digital signage'], PCW, {}),
    ('tv', 'Generico', ['Videoproiettore di rete'], 'LAN:100m', {}),
    ('tv', 'Samsung', ['QM43C', 'QM50C', 'QM55C', 'QM65C', 'QM75C', 'QM85C', 'QB43C', 'QB50C', 'QB55C', 'QB65C', 'QB75C', 'QH43C', 'QH50C', 'QH55C', 'QH65C', 'QH75C'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Samsung', ['Crystal UHD (serie DU)', 'QLED (serie Q)', 'Neo QLED (serie QN)', 'OLED (serie S)', 'Hospitality HBU8000'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'LG', ['OLED C4', 'OLED G4', 'OLED B4', 'QNED (serie 2024)', 'UHD UT80', 'Signage UH5N-E', 'Signage UL3J-E', 'Hospitality UR762H'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Sony', ['BRAVIA 7', 'BRAVIA 8', 'BRAVIA professionale BZ40L'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Philips', ['Signage D-Line BDL4050D', 'Signage Q-Line BDL4550D', 'Signage D-Line BDL5550D', 'Hospitality HFL5214U'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Panasonic', ['Z90', 'W90'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'TCL', ['C655', 'C855'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Hisense', ['U7N', 'U8N', 'A6N'], 'LAN:100m,' + WIFI, {}),
    ('tv', 'Google', ['Chromecast con Google TV'], WIFI, {}),
    ('tv', 'Amazon', ['Fire TV Stick 4K'], WIFI, {}),

    # -------------------------------------------------------------- printers
    ('printer', 'Generico', ['Stampante di rete – LAN'], PC, {}),
    ('printer', 'Generico', ['Stampante – LAN + Wi-Fi', 'Multifunzione – LAN + Wi-Fi'], PCW, {}),
    ('printer', 'Generico', ['Stampante per etichette', 'Stampante per scontrini'], 'LAN:100m', {}),
    ('printer', 'Kyocera', ['ECOSYS PA4000x', 'ECOSYS PA4500x', 'ECOSYS PA5000x', 'ECOSYS PA5500x', 'ECOSYS PA6000x', 'ECOSYS PA4000cx', 'ECOSYS PA3500cx', 'ECOSYS MA4000x', 'ECOSYS MA4000fx', 'ECOSYS MA4500ix', 'ECOSYS MA5500ifx', 'ECOSYS MA3500cix', 'ECOSYS MA3500cifx', 'ECOSYS MA4000cix', 'ECOSYS MA4000cifx', 'ECOSYS M5521cdn', 'ECOSYS M8130cidn', 'TASKalfa 2554ci', 'TASKalfa 3554ci', 'TASKalfa 4054ci', 'TASKalfa 5054ci', 'TASKalfa 4004i', 'TASKalfa 5004i'], PC, {}),
    ('printer', 'Kyocera', ['ECOSYS PA2600cwx', 'ECOSYS MA2600cwx', 'ECOSYS MA2600cwfx', 'ECOSYS PA4000wx', 'ECOSYS MA4000wifx'], PCW, {}),
    ('printer', 'HP', ['LaserJet Pro 4002dn', 'LaserJet Pro MFP 4102fdn', 'LaserJet Enterprise M611dn', 'LaserJet Enterprise M612dn', 'Color LaserJet Pro 4202dn', 'Color LaserJet Pro MFP 4302fdn', 'Color LaserJet Enterprise 5700dn', 'Color LaserJet Enterprise 6700dn', 'LaserJet Managed MFP E42540'], PC, {}),
    ('printer', 'HP', ['LaserJet Pro 4002dw', 'LaserJet Pro MFP 4102fdw', 'Color LaserJet Pro 4202dw', 'Color LaserJet Pro MFP 4302fdw', 'OfficeJet Pro 9730e'], PCW, {}),
    ('printer', 'Brother', ['HL-L5210DN', 'MFC-L5710DN'], PC, {}),
    ('printer', 'Brother', ['HL-L6410DN', 'HL-L5210DW', 'MFC-L5710DW', 'MFC-L6710DW', 'HL-L8240CDW', 'HL-L9430CDN', 'MFC-L8390CDW', 'MFC-L9630CDN', 'MFC-J6940DW'], PCW, {'desc': 'Sui modelli DN il Wi-Fi è un’opzione.'}),
    ('printer', 'Epson', ['WorkForce Pro WF-C5890DWF', 'WorkForce Pro WF-C5390DW', 'WorkForce Pro WF-C879RDWF', 'EcoTank Pro ET-5850', 'EcoTank Pro ET-16680', 'WorkForce Enterprise AM-C4000', 'WorkForce Enterprise AM-C5000', 'WorkForce Enterprise AM-C6000'], PCW, {}),
    ('printer', 'Epson', ['TM-T88VII', 'TM-T20IV', 'TM-m30III', 'ColorWorks C4000e', 'ColorWorks C6000Ae'], 'LAN:100m', {}),
    ('printer', 'Ricoh', ['IM C2010', 'IM C2510', 'IM C3010', 'IM C3510', 'IM C4510', 'IM C6010', 'IM 370F', 'IM 460F', 'P 502'], PC, {}),
    ('printer', 'Canon', ['imageRUNNER ADVANCE DX C3926i', 'imageRUNNER ADVANCE DX C3930i', 'imageRUNNER ADVANCE DX C3935i', 'imageRUNNER ADVANCE DX C5840i', 'imageRUNNER 2730i', 'i-SENSYS X 1238i II', 'i-SENSYS LBP246dw', 'i-SENSYS MF465dw'], PCW, {}),
    ('printer', 'Xerox', ['VersaLink C415', 'VersaLink B415', 'VersaLink C625', 'VersaLink B625', 'VersaLink C7120', 'VersaLink C7130', 'AltaLink C8230', 'AltaLink C8245', 'C235', 'B235'], PC, {}),
    ('printer', 'Konica Minolta', ['bizhub C250i', 'bizhub C300i', 'bizhub C360i', 'bizhub C251i', 'bizhub C301i', 'bizhub C361i', 'bizhub C451i', 'bizhub C4050i', 'bizhub C3350i', 'bizhub 4752'], PC, {}),
    ('printer', 'Sharp', ['BP-50C26', 'BP-50C31', 'BP-70C31', 'BP-70C45', 'BP-70M45'], PC, {}),
    ('printer', 'Lexmark', ['MS531dw', 'MX532adwe', 'CS531dw', 'CX532adwe', 'MX931dse', 'CX943adtse'], PC, {}),
    ('printer', 'Olivetti', ['d-COLOR MF259', 'd-COLOR MF309', 'd-COLOR MF369'], PC, {}),
    ('printer', 'Zebra', ['ZD421 (Ethernet)', 'ZD621', 'ZT231', 'ZT411', 'ZT421', 'ZT610'], 'LAN:100m', {}),

    # -------------------------------------------------------- phone systems
    ('phone_system', 'Grandstream', ['UCM6301'], 'WAN:1g,LAN:1g,Heartbeat:1g,FXS:fxs,FXO:fxo', {}),
    ('phone_system', 'Grandstream', ['UCM6302'], 'WAN:1g,LAN:1g,Heartbeat:1g,FXS *2:fxs,FXO *2:fxo', {}),
    ('phone_system', 'Grandstream', ['UCM6304'], 'WAN:1g,LAN:1g,Heartbeat:1g,FXS *4:fxs,FXO *4:fxo', {'u': 1, 'mounted': True}),
    ('phone_system', 'Grandstream', ['UCM6308'], 'WAN:1g,LAN:1g,Heartbeat:1g,FXS *8:fxs,FXO *8:fxo', {'u': 1, 'mounted': True}),
    ('phone_system', 'Grandstream', ['HT801 (adattatore ATA)'], 'LAN:100m,FXS:fxs', {}),
    ('phone_system', 'Grandstream', ['HT802 (adattatore ATA)'], 'LAN:100m,FXS *2:fxs', {}),
    ('phone_system', 'Grandstream', ['HT812 (adattatore ATA)'], 'WAN:1g,LAN:1g,FXS *2:fxs', {}),
    ('phone_system', 'Grandstream', ['HT814 (adattatore ATA)'], 'WAN:1g,LAN:1g,FXS *4:fxs', {}),
    ('phone_system', 'Grandstream', ['HT818 (adattatore ATA)'], 'WAN:1g,LAN:1g,FXS *8:fxs', {}),
    ('phone_system', 'Yeastar', ['P560', 'P570'], 'LAN:1g,WAN:1g', {'u': 1, 'mounted': True, 'desc': 'Le porte FXS, FXO, BRI, GSM ed E1 dipendono dai moduli installati: aggiungile secondo la configurazione.'}),
    ('phone_system', 'Yealink', ['T31P (telefono IP)', 'T33G (telefono IP)', 'T43U (telefono IP)', 'T46U (telefono IP)', 'T53 (telefono IP)', 'T54W (telefono IP)', 'T57W (telefono IP)'], 'Internet:1g+pd,PC:1g', {}),
    ('phone_system', 'Yealink', ['W70B (base DECT)', 'W80B (base DECT)', 'W90B (base DECT)'], 'LAN:100m+pd', {}),
    ('phone_system', 'Snom', ['D713 (telefono IP)', 'D717 (telefono IP)', 'D735 (telefono IP)', 'D785 (telefono IP)', 'D862 (telefono IP)', 'D865 (telefono IP)'], 'NET:1g+pd,PC:1g', {}),
    ('phone_system', 'Fanvil', ['X3U (telefono IP)', 'X4U (telefono IP)', 'X5U (telefono IP)', 'X6U (telefono IP)', 'X7 (telefono IP)', 'V64 (telefono IP)'], 'LAN:1g+pd,PC:1g', {}),
    ('phone_system', 'Grandstream', ['GRP2612P (telefono IP)', 'GRP2613 (telefono IP)', 'GRP2614 (telefono IP)', 'GRP2615 (telefono IP)', 'GRP2616 (telefono IP)'], 'LAN:1g+pd,PC:1g', {}),
    ('phone_system', 'Cisco', ['IP Phone 7841 (telefono IP)', 'IP Phone 8841 (telefono IP)', 'IP Phone 8851 (telefono IP)', 'Desk Phone 9841 (telefono IP)', 'Desk Phone 9851 (telefono IP)'], 'SW:1g+pd,PC:1g', {}),
    ('phone_system', 'Generico', ['Telefono IP – 2 porte'], 'LAN:1g+pd,PC:1g', {}),
    ('phone_system', 'Generico', ['Centralino IP – 1 LAN'], PC, {}),
    ('phone_system', 'Generico', ['Adattatore ATA – 2 FXS'], 'LAN:100m,FXS *2:fxs', {}),

    # ------------------------------------------------------------ intercoms
    ('intercom', '2N', ['IP Verso 2.0', 'IP Style', 'IP Uni'], 'LAN:100m+pd', {}),
    ('intercom', '2N', ['IP Force 2.0'], 'LAN:1g+pd', {}),
    ('intercom', 'BTicino', ['Classe 300EOS with Netatmo', 'Classe 100X16E', 'Classe 300X13E'], WIFI, {'desc': 'Videocitofono su impianto 2 FILI: in rete c’è solo il collegamento Wi-Fi.'}),
    ('intercom', 'Hikvision', ['DS-KV8113-WME1(C)', 'DS-KV8213-WME1(C)', 'DS-KH6320-WTE1', 'DS-KH8350-WTE1', 'DS-KV6113-WPE1(C)'], 'LAN:100m+pd,' + WIFI, {}),
    ('intercom', 'Hikvision', ['DS-KD8003-IME1(B)'], 'LAN:100m+pd', {}),
    ('intercom', 'Dahua', ['VTO2202F-P-S2', 'VTO2211G-P', 'VTO3221E-P'], 'LAN:100m+pd', {}),
    ('intercom', 'Dahua', ['VTH2621GW-P', 'VTH5422HW-W'], 'LAN:100m+pd,' + WIFI, {}),
    ('intercom', 'Akuvox', ['E12S', 'E16C', 'E18C', 'R20A', 'R27A', 'R29C', 'X912', 'X915S', 'C313', 'C315', 'S562', 'S567'], 'LAN:100m+pd', {}),
    ('intercom', 'DoorBird', ['D1101V', 'D2101V', 'D2102V', 'D2103V'], 'LAN:100m+pd,' + WIFI, {}),
    ('intercom', 'AXIS', ['I8016-LVE', 'I8116-E', 'A8207-VE Mk II'], 'LAN:100m+pd', {}),
    ('intercom', 'Generico', ['Posto esterno IP PoE', 'Monitor interno IP PoE'], 'LAN:100m+pd', {}),

    # ------------------------------------------------------- access control
    ('access_control', 'ZKTeco', ['C3-100', 'C3-200', 'C3-400', 'inBio160 Pro', 'inBio260 Pro', 'inBio460 Pro'], 'LAN:100m', {}),
    ('access_control', 'ZKTeco', ['ProFace X', 'SpeedFace-V5L', 'SenseFace 4A', 'K40', 'MB360'], 'LAN:100m', {}),
    ('access_control', 'Hikvision', ['DS-K2601T', 'DS-K2602T', 'DS-K2604T', 'DS-K2702X', 'DS-K2704X'], 'LAN:100m', {}),
    ('access_control', 'Hikvision', ['DS-K1T341AMF', 'DS-K1T342MFWX', 'DS-K1T671M', 'DS-K1T805MBFWX'], 'LAN:100m', {}),
    ('access_control', 'Dahua', ['ASC3202B', 'ASC3204B', 'ASI6214S', 'ASI7213S'], 'LAN:100m', {}),
    ('access_control', 'Ubiquiti', ['UniFi Access Hub (UA-Hub)'], 'LAN:1g+pd,Lettore *2:100m+pse', {}),
    ('access_control', 'Ubiquiti', ['UniFi Access Reader Lite', 'UniFi Access Reader Pro', 'UniFi Access G2 Reader', 'UniFi Access G2 Reader Pro'], 'LAN:100m+pd', {}),
    ('access_control', '2N', ['Access Unit 2.0', 'Access Unit M', 'Access Unit QR'], 'LAN:100m+pd', {}),
    ('access_control', 'Suprema', ['BioStation 3', 'FaceStation F2', 'BioEntry W2', 'X-Station 2', 'CoreStation 40'], 'LAN:1g+pd', {}),
    ('access_control', 'Paxton', ['Net2 Plus 1 porta', 'Net2 Entry Control Unit', 'Paxton10 Door Controller'], 'LAN:100m', {}),
    ('access_control', 'Generico', ['Controller 1 varco', 'Controller 2 varchi', 'Controller 4 varchi', 'Rilevatore presenze', 'Tornello / varco automatico'], 'LAN:100m', {}),

    # ------------------------------------------------------ video recorders
    ('nvr', 'Hikvision', ['DS-7604NXI-K1', 'DS-7608NXI-K1', 'DS-7608NXI-K2', 'DS-7616NXI-K1'], PC, {'u': 1}),
    ('nvr', 'Hikvision', ['DS-7604NXI-K1/4P'], 'LAN:1g,PoE *4:100m+pse', {}),
    ('nvr', 'Hikvision', ['DS-7608NXI-K1/8P', 'DS-7608NXI-K2/8P'], 'LAN:1g,PoE *8:100m+pse', {}),
    ('nvr', 'Hikvision', ['DS-7616NXI-K2/16P', 'DS-7632NXI-K2/16P', 'DS-7616NI-K2/16P'], 'LAN:1g,PoE *16:100m+pse', {}),
    ('nvr', 'Hikvision', ['DS-9632NXI-I8/S', 'DS-9664NXI-I8/S'], 'LAN *2:1g', {'u': 2, 'mounted': True}),
    ('nvr', 'HiLook', ['NVR-104MH-C', 'NVR-108MH-C', 'NVR-116MH-C'], 'LAN:100m', {}),
    ('nvr', 'HiLook', ['NVR-104MH-C/4P'], 'LAN:100m,PoE *4:100m+pse', {}),
    ('nvr', 'HiLook', ['NVR-108MH-C/8P'], 'LAN:100m,PoE *8:100m+pse', {}),
    ('nvr', 'Dahua', ['NVR2104HS-4KS3', 'NVR2108HS-4KS3', 'NVR4104HS-EI', 'NVR4108HS-EI', 'NVR4116HS-EI', 'NVR4216-EI', 'NVR4232-EI'], PC, {}),
    ('nvr', 'Dahua', ['NVR4108HS-P-4KS3', 'NVR4104HS-P-EI'], 'LAN:1g,PoE *4:100m+pse', {}),
    ('nvr', 'Dahua', ['NVR2108HS-8P-4KS3', 'NVR4108HS-8P-EI', 'NVR5216-8P-EI'], 'LAN:1g,PoE *8:100m+pse', {}),
    ('nvr', 'Dahua', ['NVR4216-16P-EI', 'NVR5216-16P-EI', 'NVR5232-16P-EI'], 'LAN:1g,PoE *16:100m+pse', {}),
    ('nvr', 'Dahua', ['NVR5432-EI', 'NVR5832-EI'], 'LAN *2:1g', {'u': 2, 'mounted': True}),
    ('nvr', 'TP-Link VIGI', ['NVR1004H-4P'], 'LAN:100m,PoE *4:100m+pse', {}),
    ('nvr', 'TP-Link VIGI', ['NVR1008H-8MP', 'NVR1008H-8P'], 'LAN:100m,PoE *8:100m+pse', {}),
    ('nvr', 'TP-Link VIGI', ['NVR1008H', 'NVR1016H'], 'LAN:100m', {}),
    ('nvr', 'TP-Link VIGI', ['NVR2016H', 'NVR4032H'], 'LAN *2:1g', {}),
    ('nvr', 'Reolink', ['RLN8-410'], 'LAN:1g,PoE *8:100m+pse', {}),
    ('nvr', 'Reolink', ['RLN36'], 'LAN *2:1g', {}),
    ('nvr', 'Uniview', ['NVR301-04S3', 'NVR301-08S3', 'NVR302-16E2'], PC, {}),
    ('nvr', 'Uniview', ['NVR301-04S3-P4'], 'LAN:1g,PoE *4:100m+pse', {}),
    ('nvr', 'Uniview', ['NVR301-08S3-P8'], 'LAN:1g,PoE *8:100m+pse', {}),
    ('nvr', 'Uniview', ['NVR302-16E2-P16'], 'LAN:1g,PoE *16:100m+pse', {}),
    ('nvr', 'Ajax', ['NVR (8-ch)', 'NVR (16-ch)'], 'LAN:100m', {}),
    ('nvr', 'Milestone', ['Husky IVO 350T', 'Husky IVO 700R'], 'LAN *2:1g', {}),
    ('nvr', 'Generico', ['NVR – 1 LAN', 'DVR / XVR – 1 LAN'], PC, {}),
    ('nvr', 'Generico', ['NVR 4 canali PoE'], 'LAN:1g,PoE *4:100m+pse', {}),
    ('nvr', 'Generico', ['NVR 8 canali PoE'], 'LAN:1g,PoE *8:100m+pse', {}),
    ('nvr', 'Generico', ['NVR 16 canali PoE'], 'LAN:1g,PoE *16:100m+pse', {}),
    ('camera', 'Generico', ['Telecamera IP PoE – bullet', 'Telecamera IP PoE – dome', 'Telecamera IP PoE – turret', 'Telecamera IP PoE – PTZ', 'Telecamera lettura targhe'], 'LAN:100m+pd', {}),
    ('camera', 'Generico', ['Telecamera Wi-Fi'], WIFI, {}),

    # ------------------------------------------------------------------ NAS
    ('nas', 'ASUSTOR', ['AS5402T', 'AS5404T', 'AS6702T', 'AS6704T'], 'LAN *2:2g5', {}),
    ('nas', 'ASUSTOR', ['AS3302T v2', 'AS3304T v2'], 'LAN:2g5', {}),
    ('nas', 'ASUSTOR', ['AS1102TL', 'AS1104T'], PC, {}),
    ('nas', 'Western Digital', ['My Cloud EX2 Ultra'], PC, {}),
    ('nas', 'Western Digital', ['My Cloud EX4100'], 'LAN *2:1g', {}),
    ('nas', 'Generico', ['NAS – 1 LAN'], PC, {}),
    ('nas', 'Generico', ['NAS – 2 LAN'], 'LAN *2:1g', {}),
    ('nas', 'Generico', ['NAS rack – 4 LAN + 2 SFP+'], 'LAN *4:1g,SFP+ *2:sfp+', {'u': 2, 'mounted': True}),

    # -------------------------------------------- hypervisors, servers, VMs
    ('server', 'Generico', ['Server tower – 2 LAN'], 'LAN *2:1g', {}),
    ('server', 'Generico', ['Server rack 1U – 2 LAN + management'], 'LAN *2:1g,Management:1g+mgmt', {'u': 1, 'mounted': True}),
    ('server', 'Generico', ['Server rack 2U – 4 LAN + management'], 'LAN *4:1g,Management:1g+mgmt', {'u': 2, 'mounted': True}),
    ('server', 'Generico', ['Server rack 2U – 2 SFP+ + 2 LAN + management'], 'SFP+ *2:sfp+,LAN *2:1g,Management:1g+mgmt', {'u': 2, 'mounted': True}),
    ('hypervisor', 'Generico', ['Hypervisor 1U – 4 LAN + management'], 'LAN *4:1g,Management:1g+mgmt', {'u': 1, 'mounted': True}),
    ('hypervisor', 'Generico', ['Hypervisor 2U – 4 LAN + 2 SFP+ + management'], 'LAN *4:1g,SFP+ *2:sfp+,Management:1g+mgmt', {'u': 2, 'mounted': True}),
    ('hypervisor', 'Generico', ['Mini PC Proxmox – 2 LAN 2.5G'], 'LAN *2:2g5', {}),
    ('virtual_machine', 'Generico', ['VM – 1 vNIC'], 'eth0:nic', {}),
    ('virtual_machine', 'Generico', ['VM – 2 vNIC'], 'eth0:nic,eth1:nic', {}),
    ('virtual_machine', 'Generico', ['VM – 4 vNIC'], 'eth0:nic,eth1:nic,eth2:nic,eth3:nic', {}),
    ('virtual_machine', 'Generico', ['Container LXC'], 'eth0:nic', {}),
    ('virtual_machine', 'Microsoft', ['Windows Server 2019', 'Windows Server 2022', 'Windows Server 2025', 'Windows 10', 'Windows 11'], 'Ethernet:nic', {}),
    ('virtual_machine', 'Linux', ['Debian 12', 'Debian 13', 'Ubuntu Server 22.04 LTS', 'Ubuntu Server 24.04 LTS', 'Rocky Linux 9', 'AlmaLinux 9', 'Red Hat Enterprise Linux 9', 'SUSE Linux Enterprise Server 15'], 'eth0:nic', {}),
    ('virtual_machine', 'Nethesis', ['NethServer 8', 'NethVoice'], 'eth0:nic', {}),
    ('virtual_machine', 'Nethesis', ['NethSecurity 8'], eth(0, 2, 'nic'), {'rev': 2}),
    ('virtual_machine', 'OPNsense', ['OPNsense'], 'vtnet0 (LAN):nic,vtnet1 (WAN):nic', {}),
    ('virtual_machine', 'Netgate', ['pfSense'], 'vtnet0 (WAN):nic,vtnet1 (LAN):nic', {}),
    ('virtual_machine', 'MikroTik', ['Cloud Hosted Router (CHR)'], 'ether1:nic,ether2:nic', {}),
    ('virtual_machine', 'Fortinet', ['FortiGate-VM', 'FortiAnalyzer-VM', 'FortiManager-VM'], 'port1:nic,port2:nic', {}),
    ('virtual_machine', 'Sophos', ['Firewall (virtuale)'], 'Port1:nic,Port2:nic', {}),
    ('virtual_machine', 'Cisco', ['Catalyst 9800-CL'], 'GigabitEthernet1:nic,GigabitEthernet2:nic,GigabitEthernet3:nic', {}),
    ('virtual_machine', 'VMware', ['vCenter Server Appliance'], 'eth0:nic', {}),
    ('virtual_machine', 'Proxmox', ['Backup Server', 'Mail Gateway'], 'ens18:nic', {}),
    ('virtual_machine', 'Veeam', ['Backup & Replication'], 'Ethernet:nic', {}),
    ('virtual_machine', '3CX', ['Phone System'], 'eth0:nic', {}),
    ('virtual_machine', 'Ubiquiti', ['UniFi OS Server / Network Application'], 'eth0:nic', {}),
    ('virtual_machine', 'TP-Link', ['Omada Software Controller'], 'eth0:nic', {}),
    ('virtual_machine', 'Home Assistant', ['Home Assistant OS'], 'enp0s18:nic', {}),
    ('virtual_machine', 'Zabbix', ['Zabbix Appliance'], 'eth0:nic', {}),
    ('virtual_machine', 'Synology', ['Virtual DSM'], 'LAN 1:nic', {}),

    # ------------------------------------------------- firewalls & routers
    ('firewall', 'Generico', ['Appliance OPNsense/pfSense – 4 LAN 2.5G'], 'LAN *4:2g5', {}),
    ('firewall', 'Generico', ['Appliance OPNsense/pfSense – 6 LAN 2.5G'], 'LAN *6:2g5', {}),
    ('firewall', 'Generico', ['Appliance OPNsense/pfSense 1U – 6 LAN + 2 SFP+'], 'LAN *6:1g,SFP+ *2:sfp+', {'u': 1, 'mounted': True}),
    ('firewall', 'Nethesis', ['SecurityBox Z1+'], eth(0, 4, '2g5') + ',Console:db9', {'rev': 2, 'u': 2, 'source': NETHSHOP, 'desc': 'Desktop; in rack con il vassoio opzionale, che occupa 2U. Sul pannello le porte sono numerate da 1: la 1 è eth0.'}),
    ('firewall', 'Nethesis', ['SecurityBox Z3+'], eth(0, 6, '2g5') + ',Console:ser', {'rev': 2, 'mounted': True, 'source': NETHSHOP, 'desc': 'Sul pannello le porte sono numerate da 1: la 1 è eth0.'}),
    ('firewall', 'Nethesis', ['SecurityBox Z7'], eth(0, 6, '2g5') + ',Console:ser', {'rev': 2, 'mounted': True, 'source': NETHSHOP}),
    ('firewall', 'Nethesis', ['SecurityBox Z7 SFP+'], eth(0, 2, 'sfp+') + ',' + eth(2, 6, '2g5') + ',Console:ser', {'rev': 2, 'mounted': True, 'source': NETHSHOP}),
    ('firewall', 'Nethesis', ['SecurityBox Z11'], eth(0, 4, 'sfp+') + ',' + eth(4, 8, '2g5') + ',Console:ser', {'rev': 2, 'mounted': True, 'source': NETHSHOP}),
    ('firewall', 'Nethesis', ['SecurityBox S30-3P'], eth(0, 3, '1g') + ',Console:con', {'rev': 2, 'desc': 'NethSecurity 7; staffe rack opzionali.', 'source': 'Porte da nethshop.nethesis.it (dicembre 2026); le foto non mostrano le porte: controlla sul dispositivo a quale corrisponde eth0.'}),
    ('firewall', 'Nethesis', ['NethSecurity 8 – 4 porte'], 'eth0:1g,eth1:1g,eth2:1g,eth3:1g', {}),
    ('firewall', 'Nethesis', ['NethSecurity 8 – 6 porte'], 'eth0:1g,eth1:1g,eth2:1g,eth3:1g,eth4:1g,eth5:1g', {'u': 1, 'mounted': True}),
    ('router', 'Generico', ['Router / modem operatore – 4 LAN + Wi-Fi'], 'WAN:1g,LAN *4:1g,' + WIFI, {}),
    ('router', 'Generico', ['ONT fibra (GPON)'], 'PON:pon,LAN:1g', {}),
    ('router', 'Generico', ['Router 4G/5G'], 'LAN:1g,' + WIFI, {}),
    ('access_point', 'Generico', ['Access point Wi-Fi 6 PoE'], 'LAN:1g+pd,Wi-Fi 2.4 GHz:wifi,Wi-Fi 5 GHz:wifi', {}),
    ('access_point', 'Generico', ['Access point Wi-Fi 7 PoE'], 'LAN:2g5+pd,Wi-Fi 2.4 GHz:wifi,Wi-Fi 5 GHz:wifi,Wi-Fi 6 GHz:wifi', {}),
    ('controller', 'Generico', ['Controller Wi-Fi – 1 LAN'], PC, {}),

    # -------------------------------------------------------- generic switch
    ('switch', 'Generico', ['Switch 5 porte'], 'Porta *5:1g', {}),
    ('switch', 'Generico', ['Switch 8 porte'], 'Porta *8:1g', {}),
    ('switch', 'Generico', ['Switch 8 porte PoE + 2 SFP'], 'Porta *8:1g+pse,SFP *2:sfp', {}),
    ('switch', 'Generico', ['Switch 16 porte'], 'Porta *16:1g', {'u': 1, 'mounted': True}),
    ('switch', 'Generico', ['Switch 24 porte + 4 SFP'], 'Porta *24:1g,SFP *4:sfp', {'u': 1, 'mounted': True}),
    ('switch', 'Generico', ['Switch 24 porte PoE + 4 SFP+'], 'Porta *24:1g+pse,SFP+ *4:sfp+', {'u': 1, 'mounted': True}),
    ('switch', 'Generico', ['Switch 48 porte + 4 SFP+'], 'Porta *48:1g,SFP+ *4:sfp+', {'u': 1, 'mounted': True}),
    ('switch', 'Generico', ['Switch 48 porte PoE + 4 SFP+'], 'Porta *48:1g+pse,SFP+ *4:sfp+', {'u': 1, 'mounted': True}),

    # ------------------------------------------------------ passive cabling
    ('patch_panel', 'Ubiquiti', ['UniFi Patch Panel 24 keystone'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Delock', ['Patch panel 24 keystone'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Digitus', ['Patch panel Cat6 24 porte'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Digitus', ['Patch panel Cat6A 24 porte'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'BTicino', ['BTnet patch panel 24 porte Cat6'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Legrand', ['LCS³ patch panel 24 porte Cat6', 'LCS³ patch panel 24 porte Cat6A'], 'Porta *24:key', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Generico', ['Cassetto ottico 12 LC duplex'], 'Fibra *12:keylc', {'u': 1, 'mounted': True}),
    ('patch_panel', 'Generico', ['Cassetto ottico 24 LC duplex'], 'Fibra *24:keylc', {'u': 1, 'mounted': True}),
] + [
    ('wall_outlet', vendor, [f'{line} – {n} RJ45 {cat}' for line in lines for cat in ('Cat6', 'Cat6A')], f'Presa *{n}:key' if n > 1 else 'Presa:key', {})
    for vendor, lines in {
        'BTicino': ['Living Now', 'Livinglight', 'Matix Go', 'Axolute'],
        'Vimar': ['Linea', 'Arké', 'Eikon', 'Plana'],
        'Gewiss': ['Chorusmart'],
        'ABB': ['Mylos'],
        'Legrand': ['Mosaic'],
        'Generico': ['Presa a parete', 'Torretta a pavimento', 'Scatola esterna'],
    }.items() for n in (1, 2, 3, 4)
] + [
    ('wall_outlet', 'Generico', ['Borchia ottica – 1 fibra', ], 'Fibra:keylc', {}),

    # ----------------------------------------------------- media converters
    ('media_converter', 'TP-Link', ['MC200CM', 'MC210CS'], 'LAN:1g,Fibra:sc', {}),
    ('media_converter', 'TP-Link', ['MC100CM', 'MC110CS', 'MC111CS', 'MC112CS'], 'LAN:100m,Fibra:sc100', {}),
    ('media_converter', 'D-Link', ['DMC-G01LC'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'PLANET', ['GT-802', 'GT-802S'], 'LAN:1g,Fibra:sc', {}),
    ('media_converter', 'PLANET', ['GT-805A', 'IGT-805AT'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'PLANET', ['FT-802', 'FT-802S15'], 'LAN:100m,Fibra:sc100', {}),
    ('media_converter', 'MikroTik', ['RBFTC11'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'StarTech.com', ['MCM1110SFP'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'Digitus', ['DN-82130'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'Generico', ['Media converter 1G – SC'], 'LAN:1g,Fibra:sc', {}),
    ('media_converter', 'Generico', ['Media converter 1G – LC'], 'LAN:1g,Fibra:lc', {}),
    ('media_converter', 'Generico', ['Media converter 1G – SFP'], 'LAN:1g,SFP:sfp', {}),
    ('media_converter', 'Generico', ['Media converter 10G – SFP+'], 'LAN:10g,SFP+:sfp+', {}),

    # ------------------------------------------------------------------ KVM
    ('kvm', 'ATEN', ['KH1508A'], 'KVM *8:kvm', {'u': 1, 'mounted': True}),
    ('kvm', 'ATEN', ['KH1516A'], 'KVM *16:kvm', {'u': 1, 'mounted': True}),
    ('kvm', 'ATEN', ['KN1108VA'], 'LAN *2:1g,KVM *8:kvm', {'u': 1, 'mounted': True}),
    ('kvm', 'ATEN', ['KN1116VA', 'KN2116VA'], 'LAN *2:1g,KVM *16:kvm', {'u': 1, 'mounted': True}),
    ('kvm', 'ATEN', ['CN9000', 'CN9600', 'CN9950'], PC, {}),
    ('kvm', 'PiKVM', ['V3', 'V4 Mini', 'V4 Plus'], PC, {}),
    ('kvm', 'JetKVM', ['JetKVM'], 'LAN:100m', {}),
    ('kvm', 'GL.iNet', ['Comet (GL-RM1)'], PC, {}),
    ('kvm', 'Generico', ['Console LCD 1U (senza rete)'], '', {'u': 1, 'mounted': True}),
    ('kvm', 'Generico', ['KVM over IP – 1 LAN'], PC, {}),

    # ------------------------------------------------------------------ PDU
    ('pdu', 'Generico', ['Multipresa rack 6 schuko'], 'Presa *6:schuko', {'u': 1, 'mounted': True}),
    ('pdu', 'Generico', ['Multipresa rack 8 schuko'], 'Presa *8:schuko', {'u': 1, 'mounted': True}),
    ('pdu', 'Generico', ['Multipresa rack 9 C13'], 'Presa *9:c13', {'u': 1, 'mounted': True}),
    ('ups', 'Generico', ['UPS tower', 'UPS rack'], 'Uscita *4:c13', {'u': 2}),
    ('ups', 'Generico', ['UPS rack con scheda di rete'], 'LAN:100m,Uscita *8:c13', {'u': 2, 'mounted': True}),

    # ------------------------------------------------------------------ IoT
    ('iot_device', 'Generico', ['Dispositivo IoT – LAN', 'Dispositivo IoT – PoE'], 'LAN:100m', {}),
    ('iot_device', 'Generico', ['Dispositivo IoT – Wi-Fi', 'Termostato Wi-Fi', 'Sensore Wi-Fi', 'Inverter fotovoltaico – Wi-Fi'], WIFI, {}),
    ('iot_device', 'Generico', ['Inverter fotovoltaico – LAN', 'Colonnina di ricarica – LAN', 'Centrale antintrusione – LAN', 'Centrale antincendio – LAN', 'PLC – 1 LAN', 'Gateway KNX/IP', 'Gateway Modbus TCP'], 'LAN:100m', {}),
    ('iot_device', 'Philips', ['Hue Bridge'], 'LAN:100m', {}),
    ('iot_device', 'Signify', ['Hue Bridge Pro'], 'LAN:100m,' + WIFI, {}),
    ('iot_device', 'Nabu Casa', ['Home Assistant Green', 'Home Assistant Yellow'], PC, {}),
    ('iot_device', 'Ajax', ['Hub 2 (4G)', 'Hub 2 Plus'], 'LAN:100m', {}),
    ('iot_device', 'Homey', ['Homey Pro'], WIFI, {}),
    ('iot_device', 'tado°', ['Internet Bridge'], 'LAN:100m', {}),
    ('iot_device', 'Netatmo', ['Termostato', 'Stazione meteo'], WIFI, {}),
    ('iot_device', 'BTicino', ['Smarther2 with Netatmo', 'Gateway Living Now with Netatmo'], WIFI, {}),
    ('iot_device', 'Vimar', ['Gateway View Wireless'], WIFI, {}),
    ('iot_device', 'Sonos', ['Era 100', 'Era 300'], WIFI, {}),
    ('iot_device', 'Sonos', ['Amp', 'Port'], 'LAN *2:100m,' + WIFI, {}),
    ('iot_device', 'Amazon', ['Echo (4ª gen)', 'Echo Dot (5ª gen)', 'Echo Show 8'], WIFI, {}),
    ('iot_device', 'Google', ['Nest Hub (2ª gen)', 'Nest Mini'], WIFI, {}),
    ('iot_device', 'SolarEdge', ['Home Hub'], 'LAN:100m', {}),
    ('iot_device', 'Siemens', ['SIMATIC S7-1200', 'LOGO! 8'], 'LAN:100m', {}),
    ('iot_device', 'Siemens', ['SIMATIC S7-1500 (CPU 1511-1 PN)'], 'X1 P*2:100m', {}),
    ('iot_device', 'Milesight', ['UG65 (gateway LoRaWAN)', 'UG67 (gateway LoRaWAN)'], 'LAN:1g+pd,' + WIFI, {}),

    # ---------------------------------------------------------------- other
    ('other', 'Generico', ['Iniettore PoE'], 'Dati:1g,Dati + PoE:1g+pse', {}),
    ('other', 'Generico', ['Dispositivo di rete – 1 LAN'], PC, {}),
    ('other', 'Generico', ['Smartphone'], WIFI, {}),
    ('other', 'Poly', ['Studio X32', 'Studio X52', 'Studio X72'], PCW, {}),
    ('other', 'Logitech', ['Rally Bar', 'Rally Bar Mini', 'Tap Scheduler'], PCW, {}),
    ('other', 'Crestron', ['AirMedia AM-3200-WF'], PCW, {}),
    ('other', 'Barco', ['ClickShare CX-20', 'ClickShare CX-30', 'ClickShare CX-50'], PCW, {}),
    ('other', 'Axis', ['C1310-E Mk II (altoparlante di rete)'], 'LAN:100m+pd', {}),
]


# ------------------------------------------------------------ Tecnoware UPS
# One row per machine: the battery options (/C, /2D, …) share body and
# sockets. (code, model, height in cm, rack mounted, ports, note)
TECNOWARE = 'Dati da tecnoware.com (dicembre 2026): schede, manuali e foto del retro.'
TERMINALS = 'Ingresso:in/morsetti,Uscita:out/morsetti'
SLOT = 'Scheda di rete SNMP opzionale: se è installata, aggiungi la porta LAN.'
ASSUMED = 'Il sito non descrive le connessioni: i morsetti sono dedotti dalla potenza.'


def iec(inlet, outlets, extra=''):
    return f'Ingresso:in/{inlet},Uscita *{outlets}:out/c13{extra}'


def schuko(outlets):
    return f'Ingresso:in/schuko,Uscita *{outlets}:out/schuko'


TECNOWARE_UPS = [
    ('FGCERAPLDC252', 'ERA PLUS DC 25W (9/12V, PoE, USB)', 2.8, False, 'Ingresso:in/spina 2 poli,DC:out/dc 5.5x2.5,USB:out/usb-a,PoE:100m+pse', 'PoE passivo 24/48 V sui pin 4/5 e 7/8, non 802.3af.'),
    ('FGCERAPLDC253C', 'ERA PLUS DC 25W (USB-A, USB-C)', 3.2, False, 'Ingresso:in/spina 2 poli,USB-A:out/usb-a,USB-C:out/usb-c', ''),
    ('FGCERAPL602SCH', 'ERA PLUS 600 Schuko', 14.2, False, schuko(2), ''),
    ('FGCERAPL802SCH', 'ERA PLUS 800 Schuko', 14.2, False, schuko(2), ''),
    ('FGCERAPL952SCH', 'ERA PLUS 950 Schuko', 14.2, False, schuko(2), ''),
    ('FGCERAPL1202SCH', 'ERA PLUS 1200 Schuko', 14.2, False, schuko(2), ''),
    ('FGCERAPL1602SCH', 'ERA PLUS 1600 Schuko', 14.2, False, schuko(2), ''),
    ('FGCERAPL802UNI', 'ERA PLUS 800 Universal', 14.2, False, 'Ingresso:in/uk (bs 1363),Uscita *2:out/universale', ''),
    ('FGCERAPL1202UNI', 'ERA PLUS 1200 Universal', 14.2, False, 'Ingresso:in/uk (bs 1363),Uscita *2:out/universale', ''),
    ('FGCERAPL2102IEC', 'ERA PLUS 2100 IEC', 18.2, False, iec('c14', 4, ',Filtrata *2:flt/c13'), ''),
    ('FGCERAPL2602IEC', 'ERA PLUS 2600 IEC', 18.2, False, iec('c14', 4, ',Filtrata *2:flt/c13'), ''),
    ('FGCERAPLS1002SCH', 'ERA PLUS STRIP 1000', 10, False, schuko(4) + ',Filtrata *4:flt/schuko', ''),
    ('FGCERAPL1202RSCH', 'ERA PLUS 1200 Rack', 8.8, True, 'Ingresso:in/c14,Uscita *5:out/schuko', 'Prese sul frontale.'),
    ('FGCERAPL2102RSCH', 'ERA PLUS 2100 Rack', 8.8, True, 'Ingresso:in/c14,Uscita *5:out/schuko', 'Prese sul frontale.'),
    ('FGCEXAPL1102IEC', 'EXA PLUS 1100', 28, False, iec('c14', 4, ',Filtrata *4:flt/c13'), ''),
    ('FGCEXAPL1602IEC', 'EXA PLUS 1600', 28, False, iec('c14', 4, ',Filtrata *4:flt/c13'), ''),
    ('FGCEXAPL2102IEC', 'EXA PLUS 2100', 28, False, iec('c14', 4, ',Filtrata *4:flt/c13'), ''),
    ('FGCEXAPL1553IEC', 'EXA PLUS 1550', 22, False, iec('c14', 8), SLOT),
    ('FGCEXAPL3002IEC', 'EXA PLUS 3000', 22, False, iec('c20', 8), SLOT),
    ('FGCEXAPL4502IEC', 'EXA PLUS 4500', 31.8, False, iec('c20', 8, ',Uscita 9:out/c19'), SLOT),
    ('FGCEDP1002CAB', 'EVO DSP PLUS CAB 1000', 22, False, iec('c14', 3), 'Conforme CEI 0-16. ' + SLOT),
    ('FGCEDP2002CAB', 'EVO DSP PLUS CAB 2000', 22, False, iec('c14', 4), 'Conforme CEI 0-16. ' + SLOT),
    ('FGCEDP3002CAB', 'EVO DSP PLUS CAB 3000', 31.8, False, iec('c20', 4, ',Uscita 5:out/morsetti'), 'Conforme CEI 0-16. ' + SLOT),
    ('FGCEDP802IEC', 'EVO DSP PLUS 800', 14.5, False, iec('schuko', 4), ''),
    ('FGCEDP1202IEC', 'EVO DSP PLUS 1200', 22, False, iec('c14', 3), SLOT),
    ('FGCEDP2402IEC', 'EVO DSP PLUS 2400', 22, False, iec('c14', 4), SLOT),
    ('FGCEDP3602IEC', 'EVO DSP PLUS 3600', 31.8, False, iec('c20', 4, ',Uscita 5:out/morsetti'), SLOT),
    ('FGCEDP1202RTIEC', 'EVO DSP PLUS 1200 Rack/Tower', 8.8, True, iec('c14', 8), SLOT),
    ('FGCEDP2402RTIEC', 'EVO DSP PLUS 2400 Rack/Tower', 8.8, True, iec('c14', 8), SLOT),
    ('FGCEDP3602RTIEC', 'EVO DSP PLUS 3600 Rack/Tower', 8.8, True, iec('c20', 8, ',Uscita 9:out/c19'), SLOT),
    ('FGCEDP5502MM', 'EVO DSP PLUS 5.5', 57.3, False, TERMINALS, 'La presa RJ45 sul retro è la seriale RS-232, non la rete. ' + SLOT),
    ('FGCEDP6MM2', 'EVO DSP PLUS 6.0', 68.8, False, TERMINALS, SLOT),
    ('FGCEDP10MM2', 'EVO DSP PLUS 10.0', 68.8, False, TERMINALS, SLOT),
    ('FGCEDP6MMRT', 'EVO DSP PRO 6.0 Rack/Tower', 17.2, True, TERMINALS, SLOT),
    ('FGCEDP10MMRT', 'EVO DSP PRO 10.0 Rack/Tower', 17.2, True, TERMINALS, SLOT),
    ('FGCEDP10TTRT', 'EVO DSP PRO 10.0 TT Rack/Tower', 13, True, TERMINALS, 'Trifase/trifase. ' + SLOT),
    ('FGCEDP20TTRT', 'EVO DSP PRO 20.0 TT Rack/Tower', 13, True, TERMINALS, 'Trifase/trifase. ' + SLOT),
    ('FGCEDP10TM', 'EVO DSP PLUS 10.0 TM', 82.6, False, TERMINALS, 'Trifase/monofase. ' + SLOT + ' ' + ASSUMED),
    ('FGCEDP20TM', 'EVO DSP PLUS 20.0 TM', 82.6, False, TERMINALS, 'Trifase/monofase. ' + SLOT + ' ' + ASSUMED),
    *[(f'FGCEDP{kva}TT{suffix}', f'EVO DSP PLUS {kva}.0 TT', cm, False, TERMINALS, 'Trifase/trifase. ' + SLOT)
      for kva, suffix, cm in [(10, '', 82.6), (20, '', 82.6), (30, '2', 100), (40, '2', 100), (60, '', 100), (80, '', 120), (100, '', 120),
                              (120, '', 120), (180, '', 120), (200, '', 120), (240, '', 147.5), (300, '', 147.5)]],
    *[(f'FGCEDP{kva}TMHS', f'EVO DSP PRO {kva}.0 TM Hot-Swap', 78.3, False, TERMINALS, 'Trifase/monofase. ' + SLOT + ' ' + ASSUMED) for kva in (10, 20)],
    *[(f'FGCEDP{kva}TTHS', f'EVO DSP PRO {kva}.0 TT Hot-Swap', cm, False, TERMINALS, 'Trifase/trifase. ' + SLOT + ' ' + ASSUMED)
      for kva, cm in [(10, 78.3), (20, 78.3), (30, 78.3), (40, 135), (60, 135), (80, 175), (100, 175)]],
    *[(f'FGCEDPM{kva}TT{module}M', f'EVO DSP PRO MODULAR {kva} kVA', cm, False, TERMINALS,
       f'Armadio per moduli UPS da {module} kVA, trifase. {SLOT} {ASSUMED}')
      for kva, module, cm in [(40, 10, 57.5), (80, 20, 79.7), (120, 30, 97.6), (180, 30, 97.6), (200, 50, 160), (300, 50, 200),
                              (600, 100, 200), (800, 100, 200), (1200, 100, 200)]],
]

ROWS += [
    ('ups', 'Tecnoware', [model], ports, {
        'u': int(-(-cm // 4.445)), 'mounted': mounted, 'desc': f'Codice {code}. {note}'.strip(), 'source': TECNOWARE,
    })
    for code, model, cm, mounted, ports, note in TECNOWARE_UPS
]
