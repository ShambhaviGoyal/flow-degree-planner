import test from 'node:test';import assert from 'node:assert/strict';import fs from 'node:fs';
import {protectedRouteRoles,routeAccess} from '../../frontend/lib/routeAccess.js';
import {loginRoleForDestination,destinationAfterLogin} from '../../frontend/lib/featureDestinations.js';
test('advisor account is a separate protected destination and preserves Meetings',()=>{
 assert.deepEqual(protectedRouteRoles['advisor-account'],['advisor']);assert(protectedRouteRoles['advisor-profile'].includes('advisor'));
 for(const role of ['student','advisor','admin'])assert.equal(routeAccess('advisor-account',{status:'ready',role,routeVersion:2},2),role==='advisor'?'allowed':'denied');
 assert.equal(loginRoleForDestination('advisor-account'),'advisor');assert.equal(destinationAfterLogin('advisor','advisor-account'),'advisor-account');
});
test('advisor profile registration uses the extension hook instead of replacing existing routes',()=>{
 const route=fs.readFileSync(new URL('../../frontend/pages/advisor-account/meeting-routes.jsx',import.meta.url),'utf8');
 assert(route.includes('advisor-account'));assert(!route.includes('"advisor-profile"'));
 const navbar=fs.readFileSync(new URL('../../frontend/components/AppNavbar.jsx',import.meta.url),'utf8');
 assert(navbar.includes('href: "#/advisor-profile", label: "Meetings"'));assert(navbar.includes('"#/advisor-account"'));
});
