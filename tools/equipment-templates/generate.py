#!/usr/bin/env python3
"""Builds the bundled template catalogue (see README.md in this folder).

    python3 generate.py <checkout of netbox-community/devicetype-library> [output dir]
"""
import glob
import json
import os
import re
import sys
import uuid
import zipfile
from collections import Counter, defaultdict

import yaml

import manual
import rules

NAMESPACE = uuid.UUID('6f0c5b1e-2c8f-4d0e-9d5a-7a3f5b7f3c11')
FORMAT_DATE = '2026-12-19T00:00:00+01:00'
MAX_PER_PACKAGE = 450  # the importer accepts 500
PACKAGES = {
    'rete-switch': ['switch'],
    'rete-router': ['router'],
    'rete-firewall': ['firewall'],
    'rete-wifi': ['access_point', 'controller'],
    'server-storage': ['server', 'nas', 'hypervisor', 'virtual_machine'],
    'alimentazione-kvm': ['ups', 'pdu', 'kvm'],
    'cablaggio': ['patch_panel', 'wall_outlet', 'media_converter'],
    'voce-sicurezza': ['phone_system', 'intercom', 'access_control', 'nvr'],
    'telecamere': ['camera'],
    'postazioni-iot': ['computer', 'notebook', 'tv', 'printer', 'iot_device', 'other'],
}
# Rack-mounted by default when the library gives them a height.
NEVER_MOUNTED = {'access_point', 'camera', 'intercom', 'wall_outlet', 'computer', 'notebook', 'tv', 'printer', 'iot_device', 'virtual_machine', 'access_control'}
FROM_LIBRARY = 'Porte dalla libreria NetBox devicetype-library (CC0): verificale sulla scheda tecnica del produttore.'
BY_HAND = 'Porte tipiche inserite a mano: verificale sulla scheda tecnica del produttore.'
GENERIC = 'Modello generico: adatta porte, produttore e modello al dispositivo reale.'

SPEEDS = {'100m': 100, '1g': 1000, '2g5': 2500, '5g': 5000, '10g': 10000}


def port(name, type_, media='copper', connector=None, speed=None, poe=None, description=None):
    return {'name': name[:80], 'type': type_, 'speed_mbps': speed, 'media': media, 'connector': connector,
            'poe': poe or 'none', 'vlan_mode': 'access' if type_ in ('ethernet', 'fiber', 'virtual', 'wireless', 'management') else 'none',
            'vlan_default': None, 'vlans_allowed': None, 'description': description, 'backed_by': None}


def library_port(itf, kind):
    t, name, mgmt = itf['type'], str(itf['name']), itf.get('mgmt_only')
    poe = itf.get('poe_mode')
    if t in ('lag', 'virtual', 'bridge') or 'stackwise' in t or 'stack' in t:
        return None
    if t.startswith('ieee802.11') or t in ('lte', 'gsm', 'cdma', '5g', '4g', 'other-wireless', 'ieee802.15.1', 'ieee802.15.4'):
        return port(name, 'wireless', 'wireless')
    m = re.match(r'([\d.]+)(m|g|t)?base-?(.*)', t)
    if m:
        speed = float(m[1])
        # "100base-tx" is Mbps, "100gbase" Gbps, "1000base" Mbps.
        speed = int(speed * {'g': 1000, 't': 1000000}.get(m[2], 1))
        tail = m[3]
        if re.match(r'(t1?|tx|t1s|t1l|cx4?)$', tail):
            # A dedicated port matters on servers and appliances; on an access
            # point or a camera it is simply the network port.
            is_mgmt = mgmt and kind not in ('access_point', 'camera', 'intercom', 'ups', 'pdu', 'nvr', 'kvm', 'controller', 'other', 'iot_device')
            return port(name, 'management' if is_mgmt else 'ethernet', 'copper', 'rj45', speed, poe)
        for pattern, connector in ((r'qsfpdd|qsfp-dd', 'qsfp-dd'), (r'osfp', 'osfp'), (r'qsfp(28|56|112)', 'qsfp28'), (r'qsfp', 'qsfp'),
                                   (r'sfpdd|dsfp|sfp(28|56|112)', 'sfp28'), (r'sfpp|xfp|xenpak|x2', 'sfp+'), (r'sfp|gbic', 'sfp')):
            if re.search(pattern, tail):
                return port(name, 'fiber', 'fiber', connector, speed, poe)
        return port(name, 'fiber', 'fiber', 'sc' if 'fx' in tail else 'lc', speed, poe)
    if 'gfc' in t:
        return port(name, 'fiber', 'fiber', 'qsfp' if 'qsfp' in t else 'sfp28' if 'sfp28' in t else 'sfp+', int(re.match(r'\d+', t)[0]) * 1000, None, 'Fibre Channel')
    if t.startswith('infiniband'):
        return port(name, 'fiber', 'fiber', 'qsfp28', None, None, 'InfiniBand')
    if 'pon' in t:
        return port(name, 'fiber', 'fiber', 'sc', None, None, t.upper())
    if t in ('xdsl', 't1', 'e1', 't3', 'e3', 'docsis', 'moca') or (t == 'other' and re.match(r'(?i)(fon|fxs|fxo|phone|tel|line|dsl|isdn|analog|bri)', name)):
        return port(name, 'ethernet', 'copper', 'rj45' if t in ('e1', 't1') else None if t in ('docsis', 't3', 'e3') else 'rj11', None, None, {'other': 'Telefonia', 'xdsl': 'xDSL'}.get(t, t.upper()))
    return None


CONNECTORS = {'iec-60320-c13': 'c13', 'iec-60320-c14': 'c14', 'iec-60320-c19': 'c19', 'iec-60320-c20': 'c20', 'iec-60320-c5': 'c5', 'iec-60320-c7': 'c7',
              'ita-f': 'schuko', 'ita-ef': 'schuko', 'ita-e': 'schuko', 'ita-l': 'cei-23-50', 'ita-g': 'uk (bs 1363)', 'ita-j': 'ch (type j)',
              'hdot-cx': 'c13/c19', 'eaton-c39': 'c13/c19', 'hardwired': 'morsetti', 'ubiquiti-smartpower': 'smartpower',
              'iec-60309-2p-e-6h': 'cee 2p+t', 'iec-60309-p-n-e-6h': 'cee 2p+t', 'iec-60309-3p-n-e-6h': 'cee 3p+n+t', 'iec-60309-3p-n-e-9h': 'cee 3p+n+t', 'iec-60309-3p-n-e-4h': 'cee 3p+n+t', 'iec-60309-3p-e-6h': 'cee 3p+t'}
PASSIVE = {'8p8c': ('copper', 'rj45'), 'lc': ('fiber', 'lc'), 'lc-upc': ('fiber', 'lc'), 'lc-apc': ('fiber', 'lc'), 'sc': ('fiber', 'sc'),
           'sc-upc': ('fiber', 'sc'), 'sc-apc': ('fiber', 'sc'), 'lsh-apc': ('fiber', 'e2000'), 'lsh': ('fiber', 'e2000'), 'st': ('fiber', 'st'), 'mpo': ('fiber', 'mpo')}


def convert(device, kind):
    ports = []
    if kind in ('patch_panel', 'wall_outlet'):
        for p in device.get('front-ports') or []:
            media, connector = PASSIVE.get(p.get('type'), (None, None))
            if media:
                ports.append(port(str(p['name']), 'keystone', media, connector))
        return ports
    for itf in device.get('interfaces') or []:
        p = library_port(itf, kind)
        if p:
            ports.append(p)
    # Juniper lists a dual-speed slot twice (ge-0/1/0 and xe-0/1/0).
    if device['manufacturer'] == 'Juniper':
        fast = {p['name'][3:] for p in ports if p['name'].startswith(('xe-', 'mge-'))}
        ports = [p for p in ports if not (p['name'].startswith('ge-') and p['media'] == 'fiber' and p['name'][3:] in fast)]
    if kind in ('ups', 'pdu'):
        for key in ('power-ports', 'power-outlets'):
            for p in device.get(key) or []:
                if p.get('type') == 'dc-terminal':
                    continue
                ports.append(port(str(p['name']), 'power', 'copper', CONNECTORS.get(p.get('type'), None if p.get('type') == 'other' else (p.get('type') or '')[:20] or None),
                                  description='Ingresso' if key == 'power-ports' else 'Uscita'))
    if kind == 'kvm':
        for p in device.get('console-server-ports') or []:
            if p.get('type') == 'rj-45':
                ports.append(port(str(p['name']), 'console', 'copper', 'rj45'))
    if kind in ('switch', 'router', 'firewall', 'controller', 'kvm'):
        for p in device.get('console-ports') or []:
            if p.get('type') == 'rj-45':
                ports.append(port(str(p['name']), 'console', 'copper', 'rj45'))
    return ports


def unique(ports):
    """Port names must be unique in a template, case included."""
    seen = set()
    for p in ports:
        base, n = p['name'].strip() or 'Porta', 2
        name = base
        while name in seen:
            name, n = f'{base[:72]} ({n})', n + 1
        seen.add(name)
        p['name'] = name
    return ports


def bands(label, ports):
    if re.fullmatch(rules.AP_KEEP_RADIOS, label):
        return ports
    names = ['Wi-Fi 2.4 GHz', 'Wi-Fi 5 GHz'] + (['Wi-Fi 6 GHz'] if re.fullmatch(rules.AP_SIX_GHZ, label) else [])
    return [p for p in ports if p['type'] != 'wireless'] + [port(n, 'wireless', 'wireless') for n in names]


def parse_ports(spec):
    ports = []
    for token in filter(None, spec.split(',')):
        name, what = token.rsplit(':', 1)
        what, _, flag = what.partition('+') if what not in ('sfp+',) else (what, '', '')
        count = re.search(r'\s?\*(\d+)$', name)
        names = [f'{name[:count.start()]} {i}' for i in range(1, int(count[1]) + 1)] if count else [name]
        for n in names:
            power = re.match(r'(in|out|flt)/(.+)$', what)
            if power:
                use = {'in': 'Ingresso', 'out': 'Uscita', 'flt': 'Uscita solo filtrata, senza batteria'}[power[1]]
                ports.append(port(n, 'power', 'copper', power[2], None, None, use))
            elif what in SPEEDS:
                ports.append(port(n, 'management' if flag == 'mgmt' else 'ethernet', 'copper', 'rj45', SPEEDS[what], flag if flag in ('pd', 'pse') else None))
            else:
                ports.append({
                    'sfp': lambda: port(n, 'fiber', 'fiber', 'sfp', 1000),
                    'sfp+': lambda: port(n, 'fiber', 'fiber', 'sfp+', 10000),
                    'sc': lambda: port(n, 'fiber', 'fiber', 'sc', 1000),
                    'lc': lambda: port(n, 'fiber', 'fiber', 'lc', 1000),
                    'sc100': lambda: port(n, 'fiber', 'fiber', 'sc', 100),
                    'pon': lambda: port(n, 'fiber', 'fiber', 'sc', None, None, 'GPON'),
                    'wifi': lambda: port(n, 'wireless', 'wireless'),
                    'fxs': lambda: port(n, 'ethernet', 'copper', 'rj11', None, None, 'Telefonia'),
                    'fxo': lambda: port(n, 'ethernet', 'copper', 'rj11', None, None, 'Telefonia'),
                    'key': lambda: port(n, 'keystone', 'copper', 'rj45'),
                    'keylc': lambda: port(n, 'keystone', 'fiber', 'lc'),
                    'nic': lambda: port(n, 'virtual', 'virtual'),
                    'kvm': lambda: port(n, 'console', 'copper', 'rj45'),
                    'ser': lambda: port(n, 'console', 'copper', 'rj45'),
                    'db9': lambda: port(n, 'console', 'copper', 'db9'),
                    'con': lambda: port(n, 'console', 'copper'),
                    'schuko': lambda: port(n, 'power', 'copper', 'schuko', None, None, 'Uscita'),
                    'c13': lambda: port(n, 'power', 'copper', 'c13', None, None, 'Uscita'),
                }[what]())
    return ports


def template(kind, vendor, model, ports, height, mounted, description, key=None, revision=1):
    name = model if model.lower().startswith(vendor.lower()) else f'{vendor} {model}'
    if vendor == 'Generico':
        name = model
    return {'uuid': str(uuid.uuid5(NAMESPACE, key or f'{kind}|{vendor}|{model}')), 'revision': revision, 'name': name[:120], 'type': kind,
            'vendor': None if vendor == 'Generico' else vendor[:80], 'model': None if vendor == 'Generico' else model[:80],
            'description': description, 'position_u_height': max(1, min(60, int(-(-float(height) // 1)))), 'mounted': mounted,
            'custom_fields': {}, 'icon': None, 'interfaces': unique(ports)}


def clean_model(vendor, model):
    """Drops a manufacturer repeated in the model and tidies the spelling."""
    for prefix in (vendor, 'Cisco', 'Huawei', 'Aruba' if vendor == 'HPE Aruba' else vendor, 'Tapo' if vendor == 'Tapo' else vendor, 'VIGI' if vendor == 'VIGI' else vendor, 'HPE' if vendor == 'HPE' else vendor):
        if model.lower().startswith(prefix.lower() + ' '):
            model = model[len(prefix) + 1:]
    if vendor == 'Ubiquiti':
        model = re.sub(r'^Unifi\b', 'UniFi', model)
    model = re.sub(r'\s*(Back-to-Front|Front-to-Back)$', '', model)
    return re.sub(r'\s+', ' ', model).strip()


HYPERVISORS = r'(Dell PowerEdge (R[34567][4-7]0(xs)?|R6[4-6][12]5|R7[4-6][12]5|T[3-6][4-6]0)|HPE ProLiant (Compute )?(DL3[2-8][05]|ML3[05]0?|ML110|MicroServer).*Gen1[0-2].*|Lenovo ThinkSystem SR(250 V2|530|550|630.*|650.*|645|665.*)|Fujitsu .*RX25.*|Supermicro SuperServer (5019D|SYS-E300|SYS-1).*)'


def main():
    root = sys.argv[1]
    out = sys.argv[2] if len(sys.argv) > 2 else os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'database', 'equipment-templates')
    loader = getattr(yaml, 'CSafeLoader', yaml.SafeLoader)
    by_vendor = defaultdict(list)
    wanted = {r[1] for r in rules.RULES}
    for path in sorted(glob.glob(os.path.join(root, 'device-types', '*', '*.y*ml'))):
        if os.path.basename(os.path.dirname(path)) not in wanted and not any(os.path.basename(os.path.dirname(path)).lower() == w.lower() for w in wanted):
            continue
        with open(path, encoding='utf-8') as f:
            device = yaml.load(f, Loader=loader)
        by_vendor[device['manufacturer']].append(device)

    result, names, used, unused = [], set(), set(), []

    def add(entry):
        key = entry['name'].lower()
        if key in names:
            return False
        names.add(key)
        result.append(entry)
        return True

    for kind, vendor, include, exclude, opt in rules.RULES:
        count = 0
        for d in by_vendor.get(vendor, []):
            model = str(d['model'])
            if d['slug'] in used or not re.fullmatch(include, model) or (exclude and re.fullmatch(exclude, model)):
                continue
            if count >= opt.get('limit', 10 ** 6):
                break
            shown_vendor = opt.get('vendor', vendor)
            shown = clean_model(shown_vendor, model)
            label = f'{shown_vendor} {shown}'
            ports = convert(d, kind)
            if kind == 'access_point':
                ports = bands(label, ports)
            # Without ports a template saves no work (chassis, accessories).
            if not ports and not opt.get('empty'):
                continue
            if kind == 'nas' and not any(p['type'] in ('ethernet', 'fiber') for p in ports):
                continue
            # North American sockets: not used here.
            if any((p['connector'] or '').startswith(('nema', 'cs8')) for p in ports):
                continue
            fix = rules.FIXES.get((vendor, model))
            if fix:
                for p in ports:
                    p['speed_mbps'] = fix['speed']
            height = float(d.get('u_height') or 0)
            description = FROM_LIBRARY
            if kind == 'server' and not any(p['type'] in ('ethernet', 'fiber', 'wireless') for p in ports):
                description += ' È compresa solo la porta di management: aggiungi le schede di rete installate.'
            if d['slug'] in used:
                continue
            used.add(d['slug'])
            mounted = height > 0 and kind not in NEVER_MOUNTED
            if vendor == 'Generic':
                description = GENERIC
            if add(template(kind, shown_vendor, shown, ports, height, mounted, description, key=d['slug'])):
                count += 1
            if kind == 'server' and re.fullmatch(HYPERVISORS, label):
                h = template('hypervisor', shown_vendor, shown, [dict(p) for p in ports], height, mounted, description, key=d['slug'] + '|hypervisor')
                h['name'] = (h['name'] + ' (hypervisor)')[:120]
                add(h)
        if count == 0 and exclude != '.*':
            unused.append((kind, vendor, include))

    for kind, vendor, models, spec, opt in manual.ROWS:
        for model in models:
            mounted = opt.get('mounted', False)
            description = opt.get('source') or (GENERIC if vendor == 'Generico' else BY_HAND)
            if opt.get('desc'):
                description = opt['desc'] + ' ' + description
            add(template(kind, vendor, model, parse_ports(spec), opt.get('u', 1), mounted, description, revision=opt.get('rev', 1)))

    os.makedirs(out, exist_ok=True)
    for old in glob.glob(os.path.join(out, '*.trama-templates.zip')):
        os.remove(old)
    for package, kinds in PACKAGES.items():
        entries = sorted((t for t in result if t['type'] in kinds), key=lambda t: (kinds.index(t['type']), t['name'].lower()))
        chunks = [entries[i:i + MAX_PER_PACKAGE] for i in range(0, len(entries), MAX_PER_PACKAGE)]
        for n, chunk in enumerate(chunks, 1):
            name = package + (f'-{n}' if len(chunks) > 1 else '') + '.trama-templates.zip'
            manifest = {'format': 'trama-equipment-templates', 'schema_version': 1, 'app_version': None, 'exported_at': FORMAT_DATE, 'templates': chunk}
            # A fixed date keeps the file identical when nothing changed.
            info = zipfile.ZipInfo('manifest.json', (2026, 12, 19, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            with zipfile.ZipFile(os.path.join(out, name), 'w') as z:
                z.writestr(info, json.dumps(manifest, ensure_ascii=False, separators=(',', ':')), compresslevel=9)

    print(len(result), 'templates,', sum(len(t['interfaces']) for t in result), 'ports')
    for kind, n in Counter(t['type'] for t in result).most_common():
        print(f'{n:5} {kind}')
    if unused:
        print('Rules that matched nothing:', unused)


if __name__ == '__main__':
    main()
