/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */
package app.espai.dao;

import app.espai.model.ApiUser;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Named;
import jakarta.persistence.NoResultException;
import jakarta.persistence.NonUniqueResultException;
import jakarta.persistence.TypedQuery;

/**
 * DAO class for apiUser
 */
@Named
@ApplicationScoped
public class ApiUsers extends AbstractApiUsers {

  public ApiUser getByToken(String token) {

    try {
      TypedQuery<ApiUser> query = em.createQuery(
              "SELECT a FROM ApiUser a WHERE a.apiToken = :token",
              ApiUser.class);

      query.setParameter("token", token);

      return query.getSingleResult();
    } catch (NonUniqueResultException | NoResultException ex) {
      return null;
    }
  }

}
