FROM freeradius/freeradius-server:3.2.7

COPY sql /etc/freeradius/mods-available/sql
COPY clients.conf /etc/freeradius/clients.conf

RUN ln -sf ../mods-available/sql /etc/freeradius/mods-enabled/sql \
    # Scope every SQL lookup to the ISP that owns the NAS: "<client shortname>:<User-Name>".
    && sed -i 's/^sql_user_name = .*/sql_user_name = "%{client:shortname}:%{User-Name}"/' \
        /etc/freeradius/mods-config/sql/main/mysql/queries.conf \
    && grep -q '^sql_user_name = "%{client:shortname}:%{User-Name}"' /etc/freeradius/mods-config/sql/main/mysql/queries.conf \
    # Accounting must trust the authenticated packet source, never a claimed NAS-IP-Address.
    && sed -i '0,/^preacct {/s//preacct {\n\tupdate request {\n\t\tNAS-IP-Address := "%{Packet-Src-IP-Address}"\n\t}/' \
        /etc/freeradius/sites-available/default \
    && chown -R freerad:freerad /etc/freeradius

EXPOSE 1812/udp 1813/udp
CMD ["freeradius", "-f", "-l", "stdout"]
